<?php

namespace Tests\Feature;

use App\Enums\QuoteStatus;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Quote;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Totals, editing and the life cycle. Who may approve what is in QuoteApprovalTest. */
class QuoteTest extends CrmTestCase
{
    /** Every action with a body that is valid, and the only status it starts from. */
    private const ACTIONS = [
        'update' => ['PUT', '', 'draft'],
        'delete' => ['DELETE', '', 'draft'],
        'submit' => ['POST', '/submit', 'draft'],
        'approve' => ['POST', '/approve', 'pending_approval'],
        'reject' => ['POST', '/reject', 'pending_approval'],
        'send' => ['POST', '/send', 'approved'],
        'accept' => ['POST', '/accept', 'sent'],
        'decline' => ['POST', '/decline', 'sent'],
    ];

    /** The "can" flag that announces each action. */
    private const FLAGS = [
        'update' => 'update', 'delete' => 'delete', 'submit' => 'submit', 'approve' => 'approve', 'reject' => 'approve',
        'send' => 'send', 'accept' => 'close', 'decline' => 'close',
    ];

    #[Test]
    public function a_quote_starts_as_a_draft_with_calculated_totals(): void
    {
        $this->travelTo('2026-03-11 12:00:00');
        $deal = $this->deal($this->company(attributes: ['name' => 'Cedar']), attributes: ['title' => 'Desks']);

        $response = $this->as($this->rep)->postJson('/api/quotes', [
            'deal_id' => $deal->id, 'discount_percent' => '12.5', 'tax_percent' => 11, 'valid_until' => '2026-04-01', 'notes' => 'Net 30',
            'items' => [
                ['description' => 'Desk', 'quantity' => 3, 'unit_price' => '99.99'],
                ['description' => 'Delivery', 'quantity' => 1, 'unit_price' => '33.36'],
            ],
        ])->assertCreated();

        // 299.97 + 33.36 = 333.33; 12.5% = 41.66625; 11% of 291.66 = 32.0826
        $id = $response->json('data.id');
        $response->assertExactJson(['data' => [
            'id' => $id, 'number' => sprintf('Q-2026-%04d', $id), 'status' => 'draft',
            'subtotal' => '333.33', 'discount_percent' => '12.50', 'discount_amount' => '41.67', 'net' => '291.66',
            'tax_percent' => '11.00', 'tax_amount' => '32.08', 'total' => '323.74',
            'valid_until' => '2026-04-01', 'is_expired' => false, 'notes' => 'Net 30', 'rejection_reason' => null,
            'deal' => ['id' => $deal->id, 'title' => 'Desks'], 'company' => ['id' => $deal->company_id, 'name' => 'Cedar'],
            'created_by' => ['id' => $this->rep->id, 'name' => 'Rep'], 'submitted_by' => null, 'approved_by' => null,
            'approved_at' => null, 'sent_at' => null, 'created_at' => '2026-03-11T12:00:00+00:00',
            'can' => ['update' => true, 'delete' => true, 'submit' => true, 'approve' => false, 'send' => false, 'close' => false],
            'items' => [
                ['id' => $response->json('data.items.0.id'), 'description' => 'Desk', 'quantity' => 3, 'unit_price' => '99.99', 'line_total' => '299.97'],
                ['id' => $response->json('data.items.1.id'), 'description' => 'Delivery', 'quantity' => 1, 'unit_price' => '33.36', 'line_total' => '33.36'],
            ],
        ]]);
    }

    #[Test]
    public function the_largest_quote_the_api_accepts_is_stored_exactly(): void
    {
        $quote = $this->draft($this->deal(), overrides: [
            'discount_percent' => '33.33', 'tax_percent' => '100',
            'items' => array_fill(0, 100, ['description' => 'Tower', 'quantity' => 10_000, 'unit_price' => '1000000']),
        ]);

        $this->assertSame(
            ['1000000000000.00', '333300000000.00', '666700000000.00', '666700000000.00', '1333400000000.00'],
            [$quote['subtotal'], $quote['discount_amount'], $quote['net'], $quote['tax_amount'], $quote['total']],
        );
    }

    #[Test]
    public function numbers_are_unique_and_never_reused(): void
    {
        $deal = $this->deal();
        $first = $this->draft($deal);
        $second = $this->draft($deal);
        $this->deleteJson("/api/quotes/{$second['id']}")->assertNoContent();
        $third = $this->draft($deal);

        $this->assertCount(3, array_unique([$first['number'], $second['number'], $third['number']]));
        $this->assertMatchesRegularExpression('/^Q-'.now()->year.'-\d{4}$/', $third['number']);
    }

    public static function invalidQuotes(): array
    {
        $item = ['description' => 'Desk', 'quantity' => 1, 'unit_price' => '1.00'];

        return [
            'no items' => [['items' => []], 'items'],
            'items not a list' => [['items' => ['a' => $item]], 'items'],
            'too many items' => [['items' => array_fill(0, 101, $item)], 'items'],
            'no description' => [['items' => [['description' => ''] + $item]], 'items.0.description'],
            'zero quantity' => [['items' => [['quantity' => 0] + $item]], 'items.0.quantity'],
            'half a desk' => [['items' => [['quantity' => 1.5] + $item]], 'items.0.quantity'],
            'negative price' => [['items' => [['unit_price' => '-1'] + $item]], 'items.0.unit_price'],
            'fraction of a cent' => [['items' => [['unit_price' => '1.005'] + $item]], 'items.0.unit_price'],
            'discount above 100' => [['discount_percent' => '100.01'], 'discount_percent'],
            'negative discount' => [['discount_percent' => '-5'], 'discount_percent'],
            'discount with 3 decimals' => [['discount_percent' => '10.001'], 'discount_percent'],
            'negative tax' => [['tax_percent' => '-5'], 'tax_percent'],
            'bad date' => [['valid_until' => '01/02/2030'], 'valid_until'],
        ];
    }

    #[Test]
    #[DataProvider('invalidQuotes')]
    public function invalid_input_is_refused(array $input, string $field): void
    {
        $quote = $this->draft($this->deal());
        $before = $this->snapshot();

        $this->postJson('/api/quotes', self::quotePayload($input) + ['deal_id' => $quote['deal']['id']])
            ->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->putJson("/api/quotes/{$quote['id']}", self::quotePayload($input))
            ->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertSame($before, $this->snapshot());
    }

    #[Test]
    public function an_update_replaces_the_items_and_recalculates(): void
    {
        $other = $this->draft($this->deal());
        $quote = $this->draft($this->deal(), overrides: ['items' => array_fill(0, 3, ['description' => 'Old', 'quantity' => 1, 'unit_price' => '5'])]);

        $updated = $this->putJson("/api/quotes/{$quote['id']}", [
            'discount_percent' => 10, 'deal_id' => $other['deal']['id'],
            'items' => [['description' => 'New', 'quantity' => 2, 'unit_price' => '50']],
        ])->assertOk()->json('data');

        $this->assertSame([['New', 2, '50.00', '100.00']], array_map(
            fn (array $item) => [$item['description'], $item['quantity'], $item['unit_price'], $item['line_total']], $updated['items'],
        ));
        $this->assertSame(['100.00', '10.00', '90.00'], [$updated['subtotal'], $updated['discount_amount'], $updated['total']]);
        $this->assertSame([$quote['number'], $quote['deal']], [$updated['number'], $updated['deal']], 'Number and deal stay.');
        $this->assertDatabaseCount('quote_items', 2); // the new one and the other quote's
    }

    #[Test]
    public function deleting_a_draft_removes_its_items(): void
    {
        $quote = $this->draft($this->deal());

        $this->deleteJson("/api/quotes/{$quote['id']}")->assertNoContent();
        $this->assertDatabaseEmpty('quotes');
        $this->assertDatabaseEmpty('quote_items');
    }

    public static function actionsInTheWrongStatus(): array
    {
        $cases = [];
        foreach (self::ACTIONS as $action => [, , $from]) {
            foreach (QuoteStatus::cases() as $status) {
                if ($status->value !== $from) {
                    $cases["{$action} when {$status->value}"] = [$action, $status->value];
                }
            }
        }

        return $cases;
    }

    #[Test]
    #[DataProvider('actionsInTheWrongStatus')]
    public function an_action_in_the_wrong_status_is_a_conflict_and_changes_nothing(string $action, string $status): void
    {
        $quote = $this->quoteIn($status);
        $before = $this->snapshot();

        // The admin may approve everything, so only the status can be in the way.
        $this->as($this->admin)->perform($action, $quote['id'])->assertConflict()->assertJsonStructure(['message']);
        $this->assertSame($before, $this->snapshot());
    }

    public static function openStatuses(): array
    {
        return ['draft' => ['draft'], 'pending' => ['pending_approval'], 'approved' => ['approved'], 'sent' => ['sent']];
    }

    #[Test]
    #[DataProvider('openStatuses')]
    public function a_closed_deal_blocks_every_action_except_deleting_a_draft(string $status): void
    {
        $quote = $this->quoteIn($status);
        $this->lose($quote);
        $before = $this->snapshot();
        $this->as($this->admin);

        $this->postJson('/api/quotes', self::quotePayload(['deal_id' => $quote['deal']['id']]))->assertConflict();
        foreach (array_diff(array_keys(self::ACTIONS), ['delete']) as $action) {
            $this->perform($action, $quote['id'])->assertConflict();
        }
        $this->assertSame($before, $this->snapshot());

        $this->perform('delete', $quote['id'])->assertStatus($status === 'draft' ? 204 : 409);
    }

    /** Every status with the deal open and closed (accepting a quote always closes the deal). */
    public static function quoteStates(): array
    {
        $states = [];
        foreach (QuoteStatus::cases() as $status) {
            foreach (['15', '30'] as $discount) { // 30% is more than a manager may approve
                foreach ($status === QuoteStatus::Accepted ? [false] : [true, false] as $dealIsOpen) {
                    $states["{$status->value}, {$discount}%, deal ".($dealIsOpen ? 'open' : 'closed')] = [$status->value, $discount, $dealIsOpen];
                }
            }
        }

        return $states;
    }

    #[Test]
    #[DataProvider('quoteStates')]
    public function the_can_flags_always_agree_with_what_the_api_really_allows(string $status, string $discount, bool $dealIsOpen): void
    {
        $quote = $this->quoteIn($status, discount: $discount);
        if (! $dealIsOpen && $status !== 'accepted') {
            $this->lose($quote);
        }
        // Submitted as a rep, promoted since: now a manager looking at their own request.
        $promoted = (clone $this->rep)->fill(['role' => 'manager']);

        foreach (['rep' => $this->rep, 'manager' => $this->manager, 'admin' => $this->admin, 'promoted rep' => $promoted] as $name => $user) {
            $this->as($user);
            $can = $this->getJson("/api/quotes/{$quote['id']}")->assertOk()->json('data.can');
            $this->assertSame($can, $this->getJson('/api/quotes')->json('data.0.can'), 'The list shows the same flags.');
            $this->assertSame($can, $this->getJson("/api/deals/{$quote['deal']['id']}")->json('data.quotes.0.can'), 'So does the deal.');
            $this->assertSame($can['approve'] ? 1 : 0, $this->getJson('/api/quotes?awaiting_me=1')->json('meta.total'), 'And awaiting_me.');
            $this->getJson('/api/reports/dashboard')->assertJsonPath('data.quotes_awaiting_me', $can['approve'] ? 1 : 0);

            foreach (self::FLAGS as $action => $flag) {
                // Really do it, then undo it for the next action.
                DB::beginTransaction();
                $response = $this->perform($action, $quote['id']);
                DB::rollBack();

                $this->assertContains($response->status(), [200, 204, 403, 409]);
                $this->assertSame($can[$flag], $response->isSuccessful(), "{$name}: {$action} answered {$response->status()}.");
            }
        }
    }

    public static function stagesOnSend(): array
    {
        return [
            'new' => ['new', 'proposal'],
            'qualified' => ['qualified', 'proposal'],
            'proposal' => ['proposal', 'proposal'],
            'negotiation' => ['negotiation', 'negotiation'],
        ];
    }

    #[Test]
    #[DataProvider('stagesOnSend')]
    public function sending_moves_an_early_deal_to_proposal(string $stage, string $expected): void
    {
        $this->freezeSecond();
        $deal = $this->deal(stage: $stage);

        $quote = $this->quoteIn('sent', $deal);

        $this->assertSame(now()->toIso8601String(), $quote['sent_at']);
        $response = $this->getJson("/api/deals/{$deal->id}")->assertJsonPath('data.stage', $expected);
        $this->assertSame($stage === $expected ? [] : [$expected], $response->json('data.history.*.to'));
    }

    #[Test]
    public function accepting_wins_the_deal_at_the_net_price_and_declines_the_other_open_quotes(): void
    {
        $deal = $this->deal(attributes: ['value' => 999_900]);
        $others = array_map(fn (string $status) => $this->quoteIn($status, $deal), ['draft', 'pending_approval', 'approved', 'sent', 'declined']);
        $unrelated = $this->quoteIn('sent');

        $quote = $this->draft($deal, overrides: ['discount_percent' => 10, 'tax_percent' => 20]); // 200.00, net 180.00, total 216.00
        $this->perform('submit', $quote['id'])->assertOk();
        $this->perform('send', $quote['id'])->assertOk();
        $this->perform('accept', $quote['id'])->assertOk()->assertJsonPath('data.status', 'accepted');

        $this->getJson("/api/deals/{$deal->id}")
            ->assertJsonPath('data.stage', 'won')->assertJsonPath('data.value', '180.00')
            ->assertJsonPath('data.history.1.from', 'proposal')->assertJsonPath('data.history.1.to', 'won');
        $this->assertNotNull($deal->fresh()->closed_at);
        $this->assertSame('customer', $deal->company->fresh()->type);
        foreach ($others as $other) {
            $this->assertSame(QuoteStatus::Declined, Quote::find($other['id'])->status);
        }
        $this->assertSame(QuoteStatus::Sent, Quote::find($unrelated['id'])->status);
    }

    #[Test]
    public function declining_leaves_the_deal_as_it_is(): void
    {
        $quote = $this->quoteIn('declined');

        $deal = Deal::find($quote['deal']['id']);
        $this->assertSame(['proposal', 100_000], [$deal->stage, $deal->value]);
    }

    #[Test]
    public function a_quote_expires_the_day_after_its_date_unless_it_is_decided(): void
    {
        $this->travelTo('2026-03-11 12:00:00');
        $deal = $this->deal();
        $isExpired = fn (?string $date) => $this->draft($deal, overrides: ['valid_until' => $date])['is_expired'];

        $this->assertTrue($isExpired('2026-03-10'));
        $this->assertFalse($isExpired('2026-03-11'));
        $this->assertFalse($isExpired(null));

        $declined = $this->quoteIn('declined');
        Quote::whereKey($declined['id'])->update(['valid_until' => '2026-03-10']);
        $this->getJson("/api/quotes/{$declined['id']}")->assertJsonPath('data.is_expired', false);
    }

    #[Test]
    public function the_list_can_be_searched_and_filtered(): void
    {
        $quote = $this->quoteIn('sent', $this->deal($this->company(attributes: ['name' => 'Cedar']), attributes: ['title' => 'Desks']));
        $this->draft($this->deal($this->company(attributes: ['name' => 'Atlas']), attributes: ['title' => 'Shelves']));

        foreach (['search=cedar', 'search=desk', "search={$quote['number']}", 'status=sent', "deal_id={$quote['deal']['id']}"] as $query) {
            $this->getJson("/api/quotes?{$query}")->assertOk()->assertJsonPath('data.*.id', [$quote['id']]);
        }
    }

    #[Test]
    public function the_pdf_is_only_for_people_who_may_see_the_quote(): void
    {
        $quote = $this->quoteIn('sent');

        foreach ([$this->rep, $this->manager, $this->admin] as $user) {
            $response = $this->as($user)->get("/api/quotes/{$quote['id']}/pdf")->assertOk()
                ->assertHeader('content-type', 'application/pdf')
                ->assertDownload("{$quote['number']}.pdf");
            $this->assertStringStartsWith('%PDF-', $response->getContent());
        }
        foreach ([$this->colleague, $this->otherManager, $this->outsider] as $user) {
            $this->as($user)->get("/api/quotes/{$quote['id']}/pdf")->assertNotFound();
        }
    }

    #[Test]
    public function the_pdf_shows_the_figures_and_marks_unapproved_quotes_as_draft(): void
    {
        $company = $this->company(attributes: ['name' => 'Cedar & Sons']);
        $contact = Contact::factory()->create(['company_id' => $company->id, 'name' => 'Nadia']);

        foreach (['draft' => true, 'pending_approval' => true, 'approved' => false, 'sent' => false] as $status => $marked) {
            $quote = $this->quoteIn($status, $this->deal($company, attributes: ['contact_id' => $contact->id]));
            $model = Quote::with(['items', 'company', 'deal.contact', 'creator'])->find($quote['id']);
            $view = $this->view('pdf.quote', ['quote' => $model]);

            $view->assertSeeInOrder([$quote['number'], 'Cedar & Sons', 'Nadia', 'Desk', '200.00', '15.00%', '-30.00', '170.00']);
            $marked ? $view->assertSee('DRAFT') : $view->assertDontSee('DRAFT');
        }
    }

    private function perform(string $action, int $id)
    {
        [$method, $path] = self::ACTIONS[$action];

        return $this->json($method, "/api/quotes/{$id}{$path}", self::quotePayload(['reason' => 'Too much']));
    }

    private function lose(array $quote): void
    {
        $this->as($this->rep)->postJson("/api/deals/{$quote['deal']['id']}/move", ['stage' => 'lost', 'lost_reason' => 'Price'])->assertOk();
    }
}
