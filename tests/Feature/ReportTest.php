<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;

/** Every figure was worked out by hand. The clock stands at 2026-02-15 12:00, so six months reach into 2025. */
class ReportTest extends CrmTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-02-15 12:00:00');
    }

    #[Test]
    public function an_empty_dashboard_shows_zeros_and_no_win_rate(): void
    {
        $this->as($this->rep)->getJson('/api/reports/dashboard')->assertOk()->assertExactJson(['data' => [
            'open_deals' => 0, 'open_value' => '0.00', 'weighted_value' => '0.00',
            'won_this_month' => ['count' => 0, 'value' => '0.00'], 'win_rate' => null,
            'overdue_activities' => 0, 'quotes_awaiting_me' => 0,
            'funnel' => [
                ['key' => 'new', 'count' => 0, 'value' => '0.00'],
                ['key' => 'qualified', 'count' => 0, 'value' => '0.00'],
                ['key' => 'proposal', 'count' => 0, 'value' => '0.00'],
                ['key' => 'negotiation', 'count' => 0, 'value' => '0.00'],
            ],
            'won_by_month' => array_map(
                fn (string $month) => ['month' => $month, 'count' => 0, 'value' => '0.00'],
                ['2025-09', '2025-10', '2025-11', '2025-12', '2026-01', '2026-02'],
            ),
        ]]);
    }

    #[Test]
    public function the_pipeline_figures_cover_open_deals_only(): void
    {
        $company = $this->company();
        $this->deal($company, 'new', ['value' => 100_000]);
        $this->deal($company, 'new', ['value' => 50_050]);
        $this->deal($company, 'qualified', ['value' => 200_000]);
        $this->deal($company, 'negotiation', ['value' => 33_333]);
        $this->deal($company, 'won', ['value' => 777_700]);
        $this->deal($company, 'lost', ['value' => 777_700]);
        $this->activity($company, ['due_at' => now()->subHour()]);
        $this->activity($company, ['due_at' => now()->subHour(), 'completed_at' => now()]);
        $this->activity($company);

        $data = $this->as($this->rep)->getJson('/api/reports/dashboard')->assertOk()->json('data');

        $this->assertSame(4, $data['open_deals']);
        $this->assertSame('3833.83', $data['open_value']);
        $this->assertSame('900.05', $data['weighted_value']); // 150.05 + 500.00 + 250.00 (249.9975)
        $this->assertSame([[2, '1500.50'], [1, '2000.00'], [0, '0.00'], [1, '333.33']], array_map(
            fn (array $row) => [$row['count'], $row['value']], $data['funnel'],
        ));
        $this->assertSame(1, $data['overdue_activities']);
    }

    #[Test]
    public function won_deals_are_grouped_by_month_across_the_new_year(): void
    {
        $this->closed('won', '2026-02-01 00:00:00', 70_000);
        $this->closed('won', '2026-02-15 11:00:00', 1_050);
        $this->closed('won', '2026-01-31 23:59:59', 10_000);
        $this->closed('won', '2025-12-31 23:59:59', 5_000);
        $this->closed('won', '2025-09-01 00:00:00', 2_000);
        $this->closed('won', '2025-08-31 23:59:59', 99_900); // too old
        $this->closed('won', '2025-02-15 12:00:00', 99_900); // same month last year
        $this->closed('lost', '2026-01-10 12:00:00', 99_900);

        $data = $this->as($this->rep)->getJson('/api/reports/dashboard')->assertOk()->json('data');

        $this->assertSame([
            ['2025-09', 1, '20.00'], ['2025-10', 0, '0.00'], ['2025-11', 0, '0.00'],
            ['2025-12', 1, '50.00'], ['2026-01', 1, '100.00'], ['2026-02', 2, '710.50'],
        ], array_map(fn (array $row) => [$row['month'], $row['count'], $row['value']], $data['won_by_month']));
        $this->assertSame(['count' => 2, 'value' => '710.50'], $data['won_this_month']);
    }

    #[Test]
    public function the_month_series_is_right_on_the_31st(): void
    {
        // Subtracting months from 31 August naively gives 31 June, which is 1 July.
        $this->travelTo('2026-08-31 12:00:00');

        $this->as($this->rep)->getJson('/api/reports/dashboard')
            ->assertJsonPath('data.won_by_month.*.month', ['2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08']);
    }

    #[Test]
    public function the_win_rate_looks_back_exactly_90_days(): void
    {
        $winRate = fn () => $this->as($this->rep)->getJson('/api/reports/dashboard')->json('data.win_rate');

        $this->closed('lost', '2025-11-17 11:59:59'); // 90 days and a second ago
        $this->assertNull($winRate());

        $this->closed('lost', '2025-11-17 12:00:00');
        $this->assertSame('0.0', $winRate());

        $this->closed('won', '2025-12-01 12:00:00');
        $this->closed('won', '2026-02-15 12:00:00');
        $this->assertSame('66.7', $winRate());
    }

    #[Test]
    public function reopened_deals_no_longer_count_as_won(): void
    {
        $deal = $this->closed('won', '2026-02-10 12:00:00');

        $this->as($this->manager)->postJson("/api/deals/{$deal->id}/move", ['stage' => 'negotiation'])->assertOk();

        $this->getJson('/api/reports/dashboard')
            ->assertJsonPath('data.won_this_month.count', 0)->assertJsonPath('data.win_rate', null)->assertJsonPath('data.open_deals', 1);
    }

    #[Test]
    public function the_team_report_has_one_row_per_person(): void
    {
        $company = $this->company($this->rep);
        $this->deal($company, 'new', ['value' => 10_050]);
        $this->deal($company, 'proposal', ['value' => 20_000]);
        $this->activity($company, ['due_at' => now()->subDay()]);
        $this->closed('won', '2026-02-01 12:00:00', 70_000);
        $this->closed('won', '2025-12-01 12:00:00', 1_050);
        $this->closed('lost', '2026-01-01 12:00:00', 99_900);
        $this->closed('won', '2025-11-17 11:59:59', 99_900); // before the 90 days

        $idle = fn ($user) => [
            'user' => ['id' => $user->id, 'name' => $user->name], 'open_deals' => 0, 'open_value' => '0.00',
            'won_count' => 0, 'won_value' => '0.00', 'lost_count' => 0, 'win_rate' => null, 'overdue_activities' => 0,
        ];

        $this->as($this->manager)->getJson('/api/reports/team')->assertOk()->assertExactJson(['data' => [
            $idle($this->colleague),
            $idle($this->manager),
            [
                'user' => ['id' => $this->rep->id, 'name' => 'Rep'], 'open_deals' => 2, 'open_value' => '300.50',
                'won_count' => 2, 'won_value' => '710.50', 'lost_count' => 1, 'win_rate' => '66.7', 'overdue_activities' => 1,
            ],
        ]]);
    }

    #[Test]
    public function a_sale_is_credited_to_who_made_it_even_after_the_company_changes_hands(): void
    {
        $won = $this->closed('won', '2026-02-01 12:00:00', 70_000);
        $this->deal($won->company);
        $this->as($this->manager)->putJson("/api/companies/{$won->company_id}", [
            'name' => 'Cedar', 'type' => 'customer', 'owner_id' => $this->colleague->id,
        ])->assertOk();

        $rows = $this->getJson('/api/reports/team')->assertOk()->json('data');
        $rows = array_combine(array_map(fn (array $row) => $row['user']['name'], $rows), $rows);

        $this->assertSame([1, '700.00', 0], [$rows['Rep']['won_count'], $rows['Rep']['won_value'], $rows['Rep']['open_deals']]);
        $this->assertSame([0, '0.00', 1], [$rows['Colleague']['won_count'], $rows['Colleague']['won_value'], $rows['Colleague']['open_deals']]);
    }

    /** A closed deal of the rep. */
    private function closed(string $stage, string $at, int $value = 100)
    {
        return $this->deal(stage: $stage, attributes: ['closed_at' => $at, 'value' => $value]);
    }
}
