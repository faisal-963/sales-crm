<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;

class DealBoardTest extends CrmTestCase
{
    #[Test]
    public function an_empty_board_still_shows_all_six_stages_in_order(): void
    {
        $empty = fn (string $key, int $probability) => [
            'key' => $key, 'probability' => $probability, 'count' => 0, 'total_value' => '0.00', 'deals' => [],
        ];

        $this->as($this->rep)->getJson('/api/deals/board')->assertOk()->assertExactJson(['data' => [
            $empty('new', 10), $empty('qualified', 25), $empty('proposal', 50), $empty('negotiation', 75), $empty('won', 100), $empty('lost', 0),
        ]]);
    }

    #[Test]
    public function stages_show_their_deals_with_count_and_total(): void
    {
        $company = $this->company();
        $first = $this->deal($company, 'proposal', ['value' => 10_050]);
        $second = $this->deal($company, 'proposal', ['value' => 20_001]);
        $this->deal($company, 'new');

        $board = $this->board();

        $this->assertSame([$first->id, $second->id], array_column($board['proposal']['deals'], 'id'));
        $this->assertSame([2, '300.51'], [$board['proposal']['count'], $board['proposal']['total_value']]);
        $this->assertSame([1, '1000.00'], [$board['new']['count'], $board['new']['total_value']]);
    }

    #[Test]
    public function open_deals_are_ordered_by_expected_date_with_undated_ones_last(): void
    {
        $company = $this->company();
        $undated = $this->deal($company);
        $later = $this->deal($company, attributes: ['expected_close_date' => '2030-02-01']);
        $sooner = $this->deal($company, attributes: ['expected_close_date' => '2030-01-01']);

        $this->assertSame([$sooner->id, $later->id, $undated->id], array_column($this->board()['new']['deals'], 'id'));
    }

    #[Test]
    public function closed_deals_leave_the_board_after_30_days_but_open_ones_never_do(): void
    {
        $this->travelTo('2026-03-31 12:00:00');
        $company = $this->company();
        $old = ['created_at' => '2024-01-01', 'updated_at' => '2024-01-01'];
        $open = $this->deal($company, 'negotiation', $old);

        foreach (['won', 'lost'] as $stage) {
            $kept[$stage] = $this->deal($company, $stage, ['closed_at' => '2026-03-01 12:00:00', 'value' => 500]);
            $this->deal($company, $stage, ['closed_at' => '2026-03-01 11:59:59']);
        }

        $board = $this->board();
        $this->assertSame([$open->id], array_column($board['negotiation']['deals'], 'id'));
        foreach ($kept as $stage => $deal) {
            $this->assertSame([$deal->id], array_column($board[$stage]['deals'], 'id'));
            $this->assertSame([1, '5.00'], [$board[$stage]['count'], $board[$stage]['total_value']]);
        }
    }

    #[Test]
    public function the_board_can_be_searched_and_filtered_by_owner(): void
    {
        $cedar = $this->deal($this->company($this->rep, ['name' => 'Cedar']), attributes: ['title' => 'Desks']);
        $this->deal($this->company($this->colleague, ['name' => 'Atlas']), attributes: ['title' => 'Shelves']);
        // Matches the search, but closed long ago: the search must not bring it back.
        $this->deal($cedar->company, 'won', ['title' => 'Desks', 'closed_at' => now()->subYear()]);
        $this->as($this->manager);

        foreach (['search=desk', 'search=cedar', "owner_id={$this->rep->id}"] as $query) {
            $this->assertSame([$cedar->id], $this->getJson("/api/deals/board?{$query}")->assertOk()->json('data.*.deals.*.id'), $query);
        }
    }

    /** The rep's board by stage. */
    private function board(): array
    {
        return array_column($this->as($this->rep)->getJson('/api/deals/board')->assertOk()->json('data'), null, 'key');
    }
}
