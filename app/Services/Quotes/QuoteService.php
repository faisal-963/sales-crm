<?php

namespace App\Services\Quotes;

use App\Enums\QuoteStatus;
use App\Exceptions\ConflictException;
use App\Models\Deal;
use App\Models\Quote;
use App\Models\Stage;
use App\Models\User;
use App\Services\Deals\DealService;
use App\Support\Setup;
use Closure;
use Illuminate\Support\Facades\DB;

/** The quote life cycle: draft → (pending approval →) approved → sent → accepted or declined. */
class QuoteService
{
    public function __construct(private readonly DealService $deals, private readonly Setup $setup) {}

    /** @param  array{discount_bp: int, tax_bp: int, valid_until: ?string, notes: ?string, items: list<array>}  $data */
    public function create(Deal $deal, array $data, User $user): Quote
    {
        if (! $deal->isOpen()) {
            throw new ConflictException(__('messages.quotes.deal_closed_create'));
        }

        return DB::transaction(function () use ($deal, $data, $user) {
            $quote = $deal->quotes()->create(['company_id' => $deal->company_id, 'created_by' => $user->id]);
            // Built from the id, so two quotes saved at the same moment can never get the same number.
            $quote->number = sprintf('Q-%d-%04d', $quote->created_at->year, $quote->id);

            return $this->fill($quote, $data);
        });
    }

    public function update(Quote $quote, array $data): Quote
    {
        return $this->transition($quote, 'update', fn (Quote $quote) => $this->fill($quote, $data));
    }

    public function delete(Quote $quote): void
    {
        $this->transition($quote, 'delete', fn (Quote $quote) => $quote->delete());
    }

    /** Approves at once if the discount is within the submitter's own limit; otherwise someone senior must decide. */
    public function submit(Quote $quote, User $user): Quote
    {
        return $this->transition($quote, 'submit', function (Quote $quote) use ($user) {
            $withinLimit = $quote->discount_bp <= $user->role->discountLimit();

            $quote->update([
                'status' => $withinLimit ? QuoteStatus::Approved : QuoteStatus::PendingApproval,
                'submitted_by' => $user->id,
                'approved_by' => null,
                'approved_at' => $withinLimit ? now() : null,
                'rejection_reason' => null,
            ]);
        });
    }

    public function approve(Quote $quote, User $user): Quote
    {
        return $this->transition($quote, 'approve', fn (Quote $quote) => $quote->update([
            'status' => QuoteStatus::Approved,
            'approved_by' => $user->id,
            'approved_at' => now(),
        ]));
    }

    public function reject(Quote $quote, string $reason): Quote
    {
        return $this->transition($quote, 'approve', fn (Quote $quote) => $quote->update([
            'status' => QuoteStatus::Draft,
            'rejection_reason' => $reason,
        ]));
    }

    public function send(Quote $quote, User $user): Quote
    {
        return $this->transition($quote, 'send', function (Quote $quote) use ($user) {
            $quote->update(['status' => QuoteStatus::Sent, 'sent_at' => now()]);

            // Bring the deal to the stage meant for sent quotes, unless it is already there or further.
            $keys = $this->setup->openStages()->pluck('key');
            $target = $this->setup->openStages()->firstWhere('on_quote_sent', true)?->key;

            if ($target && $keys->search($quote->deal->stage) < $keys->search($target)) {
                $this->deals->move($quote->deal, $target, $user);
            }
        });
    }

    /** The customer said yes: the deal is won at the quoted price and its other quotes are off the table. */
    public function accept(Quote $quote, User $user): Quote
    {
        return $this->transition($quote, 'close', function (Quote $quote) use ($user) {
            $quote->update(['status' => QuoteStatus::Accepted]);

            $quote->deal->quotes()
                ->whereKeyNot($quote->id)
                ->whereNotIn('status', [QuoteStatus::Accepted, QuoteStatus::Declined])
                ->update(['status' => QuoteStatus::Declined]);

            $quote->deal->update(['value' => $quote->net]);
            $this->deals->move($quote->deal, Stage::WON, $user);
        });
    }

    public function decline(Quote $quote): Quote
    {
        return $this->transition($quote, 'close', fn (Quote $quote) => $quote->update(['status' => QuoteStatus::Declined]));
    }

    /**
     * Runs a change with the quote locked, after checking that its current state permits the action.
     * The re-read matters: a second click or a colleague may have changed the status meanwhile.
     */
    private function transition(Quote $quote, string $action, Closure $change): Quote
    {
        return DB::transaction(function () use ($quote, $action, $change) {
            $quote = Quote::query()->lockForUpdate()->findOrFail($quote->id);

            if (! $quote->allows($action)) {
                throw new ConflictException($quote->deal->isOpen()
                    ? __('messages.quotes.wrong_status', ['status' => __("messages.quotes.status.{$quote->status->value}")])
                    : __('messages.quotes.deal_closed'));
            }

            $change($quote);

            return $quote;
        });
    }

    private function fill(Quote $quote, array $data): Quote
    {
        $quote->fill([
            'discount_bp' => $data['discount_bp'],
            'tax_bp' => $data['tax_bp'],
            'valid_until' => $data['valid_until'],
            'notes' => $data['notes'],
            ...QuoteCalculator::totals($data['items'], $data['discount_bp'], $data['tax_bp']),
        ])->save();

        $quote->items()->delete();
        $quote->items()->createMany(array_map(
            fn (array $item) => $item + ['line_total' => $item['quantity'] * $item['unit_price']],
            $data['items'],
        ));

        return $quote;
    }
}
