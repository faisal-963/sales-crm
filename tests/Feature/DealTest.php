<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Deal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class DealTest extends CrmTestCase
{
    #[Test]
    public function a_deal_starts_as_new_and_belongs_to_the_companys_owner(): void
    {
        $company = $this->company($this->rep, ['name' => 'Cedar']);
        $contact = Contact::factory()->create(['company_id' => $company->id, 'name' => 'Nadia']);

        // Created by the manager, but the rep looks after the company.
        $response = $this->as($this->manager)->postJson('/api/deals', [
            'company_id' => $company->id, 'title' => 'Desks', 'value' => '1250.55', 'contact_id' => $contact->id,
            'expected_close_date' => '2030-05-01', 'stage' => 'won', 'owner_id' => $this->manager->id,
        ])->assertCreated();

        $response->assertExactJson(['data' => [
            'id' => $response->json('data.id'), 'title' => 'Desks', 'value' => '1250.55', 'stage' => 'new', 'custom' => [],
            'probability' => 10, 'weighted_value' => '125.06', 'expected_close_date' => '2030-05-01', 'is_overdue' => false,
            'closed_at' => null, 'lost_reason' => null, 'owner' => ['id' => $this->rep->id, 'name' => 'Rep'],
            'company' => ['id' => $company->id, 'name' => 'Cedar'], 'contact' => ['id' => $contact->id, 'name' => 'Nadia'],
            'created_at' => $response->json('data.created_at'),
        ]]);
        $this->assertSame([[null, 'new', $this->manager->id]], $this->history($response->json('data.id')));
    }

    public static function invalidDeals(): array
    {
        return [
            'no title' => [['title' => null], 'title'],
            'no value' => [['value' => null], 'value'],
            'negative value' => [['value' => '-1'], 'value'],
            'three decimals' => [['value' => '1.001'], 'value'],
            'scientific notation' => [['value' => '1e3'], 'value'],
            'too large' => [['value' => '1000000000'], 'value'],
            'array value' => [['value' => ['1']], 'value'],
            'not a date' => [['expected_close_date' => 'soon'], 'expected_close_date'],
            'impossible date' => [['expected_close_date' => '2026-02-30'], 'expected_close_date'],
        ];
    }

    #[Test]
    #[DataProvider('invalidDeals')]
    public function invalid_input_is_refused(array $input, string $field): void
    {
        $deal = $this->deal();
        $input += ['title' => 'Desks', 'value' => '1.00', 'company_id' => $deal->company_id];

        $this->as($this->rep)->postJson('/api/deals', $input)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->putJson("/api/deals/{$deal->id}", $input)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    #[Test]
    public function every_amount_that_passes_validation_can_be_saved(): void
    {
        // Regression: ".5" and "+5" passed the "decimal" rule and then caused a 500.
        $deal = $this->deal();
        $this->as($this->rep);

        foreach (['.5' => '0.50', '5.' => '5.00', '+5' => '5.00', '-0' => '0.00', '999999999' => '999999999.00'] as $sent => $stored) {
            $this->putJson("/api/deals/{$deal->id}", ['title' => 'Desks', 'value' => (string) $sent])
                ->assertOk()->assertJsonPath('data.value', $stored);
        }
    }

    #[Test]
    public function an_update_keeps_omitted_fields_and_ignores_the_company(): void
    {
        $company = $this->company();
        $contact = Contact::factory()->create(['company_id' => $company->id]);
        $deal = $this->deal($company, 'qualified', ['contact_id' => $contact->id, 'expected_close_date' => '2030-05-01']);

        $this->as($this->rep)
            ->putJson("/api/deals/{$deal->id}", ['title' => 'New', 'value' => 7, 'company_id' => $this->company()->id, 'stage' => 'won'])
            ->assertOk()->assertJson(['data' => [
                'title' => 'New', 'value' => '7.00', 'stage' => 'qualified', 'expected_close_date' => '2030-05-01',
                'contact' => ['id' => $contact->id], 'company' => ['id' => $company->id],
            ]]);

        $this->putJson("/api/deals/{$deal->id}", ['title' => 'New', 'value' => 7, 'contact_id' => null, 'expected_close_date' => null])
            ->assertOk()->assertJsonPath('data.contact', null)->assertJsonPath('data.expected_close_date', null);
    }

    #[Test]
    public function an_open_deal_is_overdue_from_the_day_after_its_expected_date(): void
    {
        $this->travelTo('2026-03-11 12:00:00');
        $company = $this->company();
        $isOverdue = fn (string $stage, ?string $date) => $this->as($this->rep)
            ->getJson("/api/deals/{$this->deal($company, $stage, ['expected_close_date' => $date])->id}")->json('data.is_overdue');

        $this->assertTrue($isOverdue('new', '2026-03-10'));
        $this->assertFalse($isOverdue('new', '2026-03-11'));
        $this->assertFalse($isOverdue('new', null));
        $this->assertFalse($isOverdue('won', '2026-03-10'));
    }

    #[Test]
    public function open_deals_move_freely_and_every_step_is_recorded(): void
    {
        $deal = $this->createDeal();

        // Forward, skipping stages, and back again.
        foreach (['negotiation' => [75, '750.00'], 'qualified' => [25, '250.00'], 'proposal' => [50, '500.00'], 'new' => [10, '100.00']] as $stage => [$probability, $weighted]) {
            $this->move($deal, $stage)->assertOk()
                ->assertJsonPath('data.stage', $stage)
                ->assertJsonPath('data.probability', $probability)
                ->assertJsonPath('data.weighted_value', $weighted)
                ->assertJsonPath('data.closed_at', null);
        }
        $this->as($this->manager);
        $this->move($deal, 'qualified')->assertOk();

        $rep = $this->rep->id;
        $this->assertSame([
            [null, 'new', $rep], ['new', 'negotiation', $rep], ['negotiation', 'qualified', $rep], ['qualified', 'proposal', $rep],
            ['proposal', 'new', $rep], ['new', 'qualified', $this->manager->id],
        ], $this->history($deal));
    }

    #[Test]
    public function dropping_a_deal_on_its_own_stage_does_nothing(): void
    {
        $deal = $this->createDeal();

        $this->move($deal, 'new')->assertOk()->assertJsonPath('data.stage', 'new');
        $this->assertCount(1, $this->history($deal));
    }

    #[Test]
    public function winning_a_deal_closes_it_and_turns_a_lead_into_a_customer(): void
    {
        $this->freezeSecond();
        $lead = $this->deal($this->company(attributes: ['type' => 'lead']));
        $partner = $this->deal($this->company(attributes: ['type' => 'partner']));
        $this->as($this->rep);

        // A reason only makes sense for a lost deal.
        $this->move($lead->id, 'won', ['lost_reason' => 'Ignored'])->assertOk()
            ->assertJsonPath('data.closed_at', now()->toIso8601String())
            ->assertJsonPath('data.probability', 100)->assertJsonPath('data.weighted_value', '1000.00')
            ->assertJsonPath('data.lost_reason', null);
        $this->move($partner->id, 'won')->assertOk();

        $this->assertSame('customer', $lead->company->fresh()->type);
        $this->assertSame('partner', $partner->company->fresh()->type);
    }

    #[Test]
    public function losing_a_deal_needs_a_reason_and_leaves_the_lead_alone(): void
    {
        $this->freezeSecond();
        $deal = $this->deal();
        $this->as($this->rep);

        foreach ([[], ['lost_reason' => null], ['lost_reason' => '  ']] as $body) {
            $this->move($deal->id, 'lost', $body)->assertUnprocessable()->assertJsonValidationErrors('lost_reason');
        }
        $this->assertSame('new', $deal->fresh()->stage);

        $this->move($deal->id, 'lost', ['lost_reason' => 'Too expensive'])->assertOk()
            ->assertJsonPath('data.lost_reason', 'Too expensive')
            ->assertJsonPath('data.closed_at', now()->toIso8601String())
            ->assertJsonPath('data.weighted_value', '0.00');
        $this->assertSame('lead', $deal->company->fresh()->type);
    }

    #[Test]
    public function the_stage_must_exist(): void
    {
        $this->as($this->rep);
        $this->move($this->deal()->id, 'archived')->assertUnprocessable()->assertJsonValidationErrors('stage');
    }

    public static function closedStages(): array
    {
        return ['won' => ['won'], 'lost' => ['lost']];
    }

    #[Test]
    #[DataProvider('closedStages')]
    public function reps_cannot_move_a_closed_deal(string $closed): void
    {
        $deal = $this->deal(stage: $closed);
        $before = $this->snapshot();
        $this->as($this->rep);

        foreach (['new', 'qualified', 'proposal', 'negotiation', 'won', 'lost'] as $stage) {
            $this->move($deal->id, $stage, ['lost_reason' => 'x'])->assertForbidden();
        }
        $this->assertSame($before, $this->snapshot());
    }

    #[Test]
    #[DataProvider('closedStages')]
    public function a_closed_deal_only_reopens_to_negotiation(string $closed): void
    {
        $deal = $this->deal(stage: $closed, attributes: ['lost_reason' => $closed === 'lost' ? 'Price' : null]);
        $before = $this->snapshot();

        foreach ([$this->manager, $this->admin] as $user) {
            $this->as($user);
            // Including its own stage: "lost" again with another reason must not look as if it had worked.
            foreach (['new', 'qualified', 'proposal', 'won', 'lost'] as $stage) {
                $this->move($deal->id, $stage, ['lost_reason' => 'Another reason'])->assertConflict();
            }
        }
        $this->assertSame($before, $this->snapshot());

        $this->as($this->manager);
        $this->move($deal->id, 'negotiation')->assertOk()
            ->assertJsonPath('data.stage', 'negotiation')
            ->assertJsonPath('data.closed_at', null)
            ->assertJsonPath('data.lost_reason', null);
        $this->assertSame([[$closed, 'negotiation', $this->manager->id]], $this->history($deal->id));
    }

    #[Test]
    public function reopening_a_won_deal_withdraws_the_accepted_quote(): void
    {
        $quote = $this->quoteIn('accepted');

        $this->as($this->manager);
        $this->move($quote['deal']['id'], 'negotiation')->assertOk();

        $this->getJson("/api/quotes/{$quote['id']}")->assertJsonPath('data.status', 'declined');
        $this->draft(Deal::find($quote['deal']['id'])); // and a new offer can be made
    }

    #[Test]
    public function a_reopened_deal_goes_to_the_companys_current_owner(): void
    {
        $company = $this->company($this->colleague);
        $deal = $this->deal($company, 'won', ['owner_id' => $this->rep->id]);

        $this->as($this->manager);
        $this->move($deal->id, 'negotiation')->assertOk()->assertJsonPath('data.owner.id', $this->colleague->id);
    }

    #[Test]
    #[DataProvider('closedStages')]
    public function a_closed_deal_cannot_be_edited(string $closed): void
    {
        $deal = $this->deal(stage: $closed);
        $before = $this->snapshot();

        $this->as($this->admin)->putJson("/api/deals/{$deal->id}", ['title' => 'New', 'value' => 1])->assertConflict();
        $this->assertSame($before, $this->snapshot());
    }

    #[Test]
    public function a_deal_with_quotes_cannot_be_deleted(): void
    {
        $deal = $this->deal();
        $quote = $this->draft($deal);

        $this->deleteJson("/api/deals/{$deal->id}")->assertConflict();
        $this->assertModelExists($deal);

        $this->deleteJson("/api/quotes/{$quote['id']}")->assertNoContent();
        $this->deleteJson("/api/deals/{$deal->id}")->assertNoContent();
        $this->assertModelMissing($deal);
    }

    #[Test]
    public function the_details_include_history_quotes_and_activities(): void
    {
        $deal = Deal::findOrFail($this->createDeal());
        $this->move($deal->id, 'qualified');
        $quote = $this->draft($deal);
        $activity = $this->activity($deal->company, ['deal_id' => $deal->id]);
        $this->activity($deal->company); // about the company, not this deal

        $response = $this->getJson("/api/deals/{$deal->id}")->assertOk()
            ->assertJsonPath('data.quotes.*.id', [$quote['id']])
            ->assertJsonPath('data.activities.*.id', [$activity->id])
            ->assertJsonPath('data.history.*.to', ['new', 'qualified'])
            ->assertJsonPath('data.history.1.user', ['id' => $this->rep->id, 'name' => 'Rep']);
        $this->assertNotNull($response->json('data.history.0.at'));
    }

    #[Test]
    public function the_list_can_be_searched_and_filtered(): void
    {
        $cedar = $this->company(attributes: ['name' => 'Cedar']);
        $this->deal($cedar, 'qualified', ['title' => 'Desks']);
        $this->deal($this->company($this->colleague, ['name' => 'Atlas']), attributes: ['title' => 'Shelves']);
        $this->as($this->manager);

        foreach (['search=desk', 'search=cedar', 'stage=qualified', "company_id={$cedar->id}", "owner_id={$this->rep->id}"] as $query) {
            $this->assertSame(['Desks'], $this->getJson("/api/deals?{$query}")->assertOk()->json('data.*.title'), $query);
        }
        $this->assertSame(['Shelves', 'Desks'], $this->getJson('/api/deals')->json('data.*.title')); // newest first
    }

    #[Test]
    public function the_list_can_be_limited_to_open_deals(): void
    {
        $company = $this->company();
        $this->deal($company, 'proposal', ['title' => 'Open']);
        $this->deal($company, 'won', ['title' => 'Won']);
        $this->deal($company, 'lost', ['title' => 'Lost']);
        $this->as($this->rep);

        $this->assertSame(['Open'], $this->getJson('/api/deals?open=1')->assertOk()->json('data.*.title'));
    }

    /** A deal by the rep, created through the API so that its history is complete. */
    private function createDeal(): int
    {
        return $this->as($this->rep)
            ->postJson('/api/deals', ['company_id' => $this->company()->id, 'title' => 'Desks', 'value' => '1000'])
            ->assertCreated()->json('data.id');
    }

    private function move(int $id, string $stage, array $body = [])
    {
        return $this->postJson("/api/deals/{$id}/move", ['stage' => $stage] + $body);
    }

    /** [[from, to, user id], ...] */
    private function history(int $id): array
    {
        return array_map(
            fn (array $step) => [$step['from'], $step['to'], $step['user']['id']],
            $this->getJson("/api/deals/{$id}")->assertOk()->json('data.history'),
        );
    }

    #[Test]
    public function a_closed_deal_cannot_be_deleted_because_reports_depend_on_it(): void
    {
        foreach (['won', 'lost'] as $stage) {
            $deal = $this->deal(stage: $stage);

            $this->as($this->admin)->deleteJson("/api/deals/{$deal->id}")->assertConflict();
            $this->assertModelExists($deal);
        }
    }
}
