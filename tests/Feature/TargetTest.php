<?php

namespace Tests\Feature;

use App\Models\SalesTarget;
use PHPUnit\Framework\Attributes\Test;

/** Monthly targets. The clock stands at 14 February 2026: half of the month is over. */
class TargetTest extends CrmTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-02-14 12:00:00');
    }

    #[Test]
    public function a_manager_sets_targets_and_sees_how_far_everybody_is(): void
    {
        $this->won('2026-02-01 00:00:00', 30_000);
        $this->won('2026-02-14 11:00:00', 15_050);
        $this->won('2026-01-31 23:59:59', 99_900);

        $this->as($this->manager)->putJson('/api/targets', ['month' => '2026-02', 'targets' => [
            ['user_id' => $this->rep->id, 'amount' => '900.00'],
            ['user_id' => $this->colleague->id, 'amount' => '100'],
            ['user_id' => $this->manager->id, 'amount' => null],
        ]])->assertOk();

        $this->getJson('/api/targets')->assertOk()->assertExactJson(['data' => [
            'month' => '2026-02',
            'month_passed' => 50,
            'team' => ['target' => '1000.00', 'won' => '450.50', 'percent' => 45],
            'people' => [
                ['user' => ['id' => $this->colleague->id, 'name' => 'Colleague'], 'target' => '100.00', 'won' => '0.00', 'percent' => 0],
                ['user' => ['id' => $this->manager->id, 'name' => 'Manager'], 'target' => null, 'won' => '0.00', 'percent' => null],
                ['user' => ['id' => $this->rep->id, 'name' => 'Rep'], 'target' => '900.00', 'won' => '450.50', 'percent' => 50],
            ],
        ]]);
    }

    #[Test]
    public function an_empty_amount_removes_the_target(): void
    {
        $save = fn (?string $amount) => $this->as($this->manager)
            ->putJson('/api/targets', ['month' => '2026-02', 'targets' => [['user_id' => $this->rep->id, 'amount' => $amount]]])->assertOk();

        $save('900.00');
        $save('950.00');
        $this->assertSame([95_000], SalesTarget::pluck('amount')->all());

        $save(null);
        $this->assertSame(0, SalesTarget::count());
    }

    #[Test]
    public function a_rep_sees_only_their_own_target_and_cannot_change_it(): void
    {
        $this->assertSame(['Rep'], $this->as($this->rep)->getJson('/api/targets')->json('data.people.*.user.name'));

        $this->putJson('/api/targets', ['month' => '2026-02', 'targets' => [['user_id' => $this->rep->id, 'amount' => '1']]])->assertForbidden();
    }

    #[Test]
    public function a_manager_cannot_set_the_target_of_another_team(): void
    {
        $this->as($this->manager)
            ->putJson('/api/targets', ['month' => '2026-02', 'targets' => [['user_id' => $this->outsider->id, 'amount' => '1']]])
            ->assertJsonValidationErrors('targets.0.user_id');
    }

    #[Test]
    public function other_months_are_over_or_have_not_started(): void
    {
        $passed = fn (string $month) => $this->as($this->rep)->getJson("/api/targets?month={$month}")->json('data.month_passed');

        $this->assertSame([100, 0], [$passed('2026-01'), $passed('2026-03')]);
        $this->getJson('/api/targets?month=soon')->assertJsonValidationErrors('month');
    }

    private function won(string $at, int $value): void
    {
        $this->deal(stage: 'won', attributes: ['closed_at' => $at, 'value' => $value]);
    }
}
