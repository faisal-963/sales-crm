<?php

namespace App\Services\Deals;

use App\Enums\QuoteStatus;
use App\Exceptions\ConflictException;
use App\Models\Choice;
use App\Models\Company;
use App\Models\Deal;
use App\Models\Stage;
use App\Models\User;
use App\Support\Setup;
use Illuminate\Support\Facades\DB;

/** Every stage change goes through this class, so the history and the closing rules always apply. */
class DealService
{
    public function __construct(private readonly Setup $setup) {}

    /** A new deal starts in the first stage of the pipeline. */
    public function create(Company $company, array $data, User $user): Deal
    {
        return DB::transaction(function () use ($company, $data, $user) {
            $first = $this->setup->openStages()->first()->key;
            $deal = $company->deals()->create($data + ['owner_id' => $company->owner_id, 'stage' => $first]);
            $deal->stageChanges()->create(['to_stage' => $first, 'user_id' => $user->id]);

            return $deal;
        });
    }

    public function update(Deal $deal, array $data): Deal
    {
        if (! $deal->isOpen()) {
            throw new ConflictException(__('messages.deals.closed_edit'));
        }

        $deal->update($data);

        return $deal;
    }

    /** Moves a deal to another stage, given by its key. Who may reopen a closed deal is checked in MoveDealRequest. */
    public function move(Deal $deal, string $to, User $user, ?string $lostReason = null): Deal
    {
        return DB::transaction(function () use ($deal, $to, $user, $lostReason) {
            // Lock and re-read, so two people moving the same card do not write a contradictory history.
            $deal = Deal::query()->lockForUpdate()->findOrFail($deal->id);
            $from = $deal->stage;
            $wasOpen = $deal->isOpen();
            $staysOpen = ! in_array($to, Stage::CLOSED, true);

            if ($from === $to && $wasOpen) {
                return $deal;
            }

            if (! $wasOpen) {
                $this->assertReopening($to);
                // The customer's earlier "yes" no longer stands.
                $deal->quotes()->where('status', QuoteStatus::Accepted)->update(['status' => QuoteStatus::Declined]);
            }

            $deal->update([
                'stage' => $to,
                'closed_at' => $staysOpen ? null : now(),
                'lost_reason' => $to === Stage::LOST ? $lostReason : null,
            ]);

            // A reopened deal belongs to whoever looks after the company now.
            if (! $wasOpen) {
                $deal->update(['owner_id' => $deal->company->owner_id]);
            }

            $deal->stageChanges()->create(['from_stage' => $from, 'to_stage' => $to, 'user_id' => $user->id]);

            if ($to === Stage::WON && $deal->company->type === Choice::LEAD) {
                $deal->company->update(['type' => Choice::CUSTOMER]);
            }

            return $deal;
        });
    }

    /** A closed deal comes back one step before the end: in the last open stage. */
    private function assertReopening(string $to): void
    {
        $last = $this->setup->openStages()->last();

        if ($to !== $last->key) {
            throw new ConflictException(__('messages.deals.closed_reopen', ['stage' => $last->text()]));
        }
    }
}
