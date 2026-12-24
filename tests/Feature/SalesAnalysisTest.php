<?php

namespace Tests\Feature;

use App\Models\Deal;
use App\Models\SalesTarget;
use PHPUnit\Framework\Attributes\Test;

/** The Reports page. The clock stands at 15 February 2026. */
class SalesAnalysisTest extends CrmTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-02-15 12:00:00');
    }

    #[Test]
    public function the_forecast_puts_open_deals_in_the_month_they_should_close(): void
    {
        $this->open('2026-02-14', 1_000); // late: yesterday
        $this->open('2026-02-15', 2_000);
        $this->open('2026-02-28', 3_000, 'negotiation');
        $this->open('2026-07-31', 4_000);
        $this->open('2026-08-01', 5_000); // after the six months
        $this->open(null, 6_000);
        $this->deal(stage: 'won', attributes: ['value' => 70_000]);
        SalesTarget::create(['user_id' => $this->rep->id, 'month' => '2026-02', 'amount' => 100_000]);

        $data = $this->report('forecast');

        $this->assertSame(['2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07'], array_column($data['months'], 'month'));
        $this->assertSame([2, 0, 0, 0, 0, 1], array_column($data['months'], 'count'));
        $this->assertSame(['50.00', '24.50'], [$data['months'][0]['value'], $data['months'][0]['weighted']]); // 10% of 20 + 75% of 30
        $this->assertSame(['10.00', '50.00', '60.00'], [$data['late']['value'], $data['later']['value'], $data['undated']['value']]);
        $this->assertSame(['target' => '1000.00', 'won' => '700.00', 'percent' => 70], $data['this_month']);
    }

    #[Test]
    public function lost_deals_are_grouped_by_reason_and_by_the_stage_they_were_lost_in(): void
    {
        $this->lose('proposal', 'Too expensive', 10_000);
        $this->lose('proposal', ' too expensive. ', 20_000);
        $this->lose('negotiation', 'Postponed', 90_000);
        $this->deal(stage: 'won');
        $this->deal(stage: 'lost', attributes: ['closed_at' => now()->subYear()->subDay(), 'lost_reason' => 'Long ago']);

        $data = $this->report('losses');

        $this->assertSame([
            ['reason' => 'Too expensive', 'count' => 2, 'value' => '300.00'],
            ['reason' => 'Postponed', 'count' => 1, 'value' => '900.00'],
        ], $data['reasons']);
        $this->assertSame([['new', 0], ['qualified', 0], ['proposal', 2], ['negotiation', 1]], array_map('array_values', $data['stages']));
        $this->assertSame(['count' => 3, 'value' => '1200.00'], $data['total']);
        $this->assertSame(1, $data['won_count']);
    }

    #[Test]
    public function the_stage_times_show_the_average_and_what_is_slow(): void
    {
        $this->travelTo('2026-01-01 12:00:00');
        [$first, $second, $stuck] = [$this->newDeal('First'), $this->newDeal('Second'), $this->newDeal('Stuck')];
        $this->travelTo('2026-01-05 12:00:00');
        $this->move($first, 'proposal'); // 4 days in "new"
        $this->travelTo('2026-01-11 12:00:00');
        $this->move($second, 'proposal'); // 10 days in "new"
        $this->travelTo('2026-02-15 12:00:00');
        $this->move($first, 'won');
        $this->move($second, 'won');
        $this->newDeal('Fresh');

        $data = $this->report('stage-times');

        $this->assertEquals([['new', 7, 2], ['qualified', null, 0], ['proposal', 38, 0], ['negotiation', null, 0]], array_map('array_values', $data['stages']));
        $this->assertSame([[$stuck, 'Stuck', 45]], array_map(fn ($row) => [$row['id'], $row['title'], $row['days']], $data['slow']));
    }

    #[Test]
    public function the_best_clients_and_products_come_from_won_deals(): void
    {
        $cedar = $this->company(attributes: ['name' => 'Cedar']);
        $atlas = $this->company(attributes: ['name' => 'Atlas']);
        $this->quoteIn('accepted', $this->deal($cedar)); // two desks at 100.00, 15% off
        $this->quoteIn('sent', $this->deal($cedar));
        $this->deal($atlas, 'won', ['value' => 90_000]);
        $this->deal($atlas, 'won', ['value' => 90_000, 'closed_at' => now()->subYear()->subDay()]);

        $data = $this->report('best');

        $this->assertSame([['Atlas', 1, '900.00'], ['Cedar', 1, '170.00']], array_map(fn ($row) => [$row['name'], $row['count'], $row['value']], $data['clients']));
        $this->assertSame([['name' => 'Desk', 'quantity' => 2, 'value' => '200.00']], $data['products']);
        $this->assertSame('1070.00', $data['total']);
    }

    #[Test]
    public function nobody_sees_the_figures_of_other_teams(): void
    {
        $theirs = $this->company($this->outsider);
        $this->deal($theirs, 'new', ['expected_close_date' => '2026-02-20']);
        $this->deal($theirs, 'won');
        $this->deal($theirs, 'lost', ['lost_reason' => 'Theirs']);

        $this->assertSame(0, $this->report('forecast')['months'][0]['count']);
        $this->assertSame([], $this->report('losses')['reasons']);
        $this->assertSame([], $this->report('best')['clients']);
        $this->assertSame([], $this->report('stage-times')['slow']);
    }

    private function report(string $name): array
    {
        return $this->as($this->rep)->getJson("/api/reports/{$name}")->assertOk()->json('data');
    }

    private function open(?string $closes, int $value, string $stage = 'new'): void
    {
        $this->deal(stage: $stage, attributes: ['expected_close_date' => $closes, 'value' => $value]);
    }

    private function newDeal(string $title): int
    {
        return $this->as($this->rep)->postJson('/api/deals', ['company_id' => $this->company()->id, 'title' => $title, 'value' => '100.00'])->assertCreated()->json('data.id');
    }

    private function move(int $deal, string $stage, ?string $reason = null): void
    {
        $this->as($this->rep)->postJson("/api/deals/{$deal}/move", ['stage' => $stage, 'lost_reason' => $reason])->assertOk();
    }

    private function lose(string $from, string $reason, int $value): void
    {
        $deal = $this->newDeal('Lost');
        $this->move($deal, $from);
        Deal::whereKey($deal)->update(['value' => $value]);
        $this->move($deal, 'lost', $reason);
    }
}
