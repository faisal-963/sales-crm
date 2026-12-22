<?php

namespace Tests\Feature;

use App\Models\Company;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class ActivityTest extends CrmTestCase
{
    private const BODY = ['type' => 'call', 'subject' => 'Call back', 'due_at' => '2030-01-01T10:00:00Z'];

    #[Test]
    public function an_activity_is_assigned_to_the_companys_owner(): void
    {
        $deal = $this->deal($this->company($this->rep, ['name' => 'Cedar']), attributes: ['title' => 'Desks']);

        $response = $this->as($this->manager)
            ->postJson('/api/activities', self::BODY + ['company_id' => $deal->company_id, 'deal_id' => $deal->id, 'user_id' => $this->manager->id])
            ->assertCreated();

        $response->assertExactJson(['data' => [
            'id' => $response->json('data.id'), 'type' => 'call', 'subject' => 'Call back', 'notes' => null, 'outcome' => null,
            'due_at' => '2030-01-01T10:00:00+00:00', 'completed_at' => null, 'status' => 'upcoming',
            'assignee' => ['id' => $this->rep->id, 'name' => 'Rep'], 'company' => ['id' => $deal->company_id, 'name' => 'Cedar'],
            'deal' => ['id' => $deal->id, 'title' => 'Desks'],
        ]]);
    }

    #[Test]
    public function input_is_validated(): void
    {
        $company = $this->company();
        $this->as($this->rep);

        $this->postJson('/api/activities')->assertUnprocessable()->assertJsonValidationErrors(['company_id', 'type', 'subject', 'due_at']);
        $this->postJson('/api/activities', ['company_id' => $company->id, 'type' => 'fax', 'due_at' => 'someday'] + self::BODY)
            ->assertUnprocessable()->assertJsonValidationErrors(['type', 'due_at']);
    }

    #[Test]
    public function an_update_keeps_omitted_fields(): void
    {
        $deal = $this->deal();
        $activity = $this->activity($deal->company, ['deal_id' => $deal->id, 'notes' => 'Bring samples']);

        $this->as($this->rep)->putJson("/api/activities/{$activity->id}", self::BODY)->assertOk()
            ->assertJsonPath('data.subject', 'Call back')
            ->assertJsonPath('data.notes', 'Bring samples')
            ->assertJsonPath('data.deal.id', $deal->id);

        $this->putJson("/api/activities/{$activity->id}", self::BODY + ['notes' => null, 'deal_id' => null])->assertOk()
            ->assertJsonPath('data.notes', null)->assertJsonPath('data.deal', null);
    }

    #[Test]
    public function due_at_is_converted_from_the_clients_offset(): void
    {
        $company = $this->company();
        $this->as($this->rep);

        $create = fn (string $dueAt) => $this->postJson('/api/activities', ['company_id' => $company->id, 'due_at' => $dueAt] + self::BODY)
            ->assertCreated()->json('data');

        $activity = $create('2030-01-01T00:30:00+03:00');
        $this->assertSame('2029-12-31T21:30:00+00:00', $activity['due_at']);
        $this->assertDatabaseHas('activities', ['id' => $activity['id'], 'due_at' => '2029-12-31 21:30:00']);

        $this->putJson("/api/activities/{$activity['id']}", ['due_at' => '2030-01-01T10:00:00-05:00'] + self::BODY)
            ->assertOk()->assertJsonPath('data.due_at', '2030-01-01T15:00:00+00:00');

        // The same moment for an app that runs in another timezone.
        $this->useTimezone('Asia/Damascus');
        $activity = $create('2030-01-01T10:00:00Z');
        $this->assertSame('2030-01-01T13:00:00+03:00', $activity['due_at']);
        $this->assertDatabaseHas('activities', ['id' => $activity['id'], 'due_at' => '2030-01-01 13:00:00']);
    }

    /** The clock stands at Wednesday 2026-03-11 12:00:00. */
    public static function dueTimes(): array
    {
        return [
            'yesterday' => ['2026-03-10 23:59:59', 'overdue'],
            'earlier today' => ['2026-03-11 00:00:00', 'overdue'],
            'a second ago' => ['2026-03-11 11:59:59', 'overdue'],
            'right now' => ['2026-03-11 12:00:00', 'today'],
            'the last second of today' => ['2026-03-11 23:59:59', 'today'],
            'the first second of tomorrow' => ['2026-03-12 00:00:00', 'upcoming'],
        ];
    }

    #[Test]
    #[DataProvider('dueTimes')]
    public function status_filter_counts_and_field_agree_at_every_boundary(string $dueAt, string $expected): void
    {
        $company = $this->company();
        $open = $this->activity($company, ['due_at' => $dueAt]);
        $done = $this->activity($company, ['due_at' => $dueAt, 'completed_at' => '2026-03-11 09:00:00']);
        $this->as($this->rep);

        // A real clock is almost never at a whole second, but the database stores whole seconds.
        foreach (['2026-03-11 12:00:00', '2026-03-11 12:00:00.700000'] as $now) {
            $this->travelTo($now);

            foreach (['overdue', 'today', 'upcoming'] as $status) {
                $rows = $this->getJson("/api/activities?status={$status}")->assertOk()->json('data');
                $this->assertSame($status === $expected ? [[$open->id, $expected]] : [], $this->idsAndStatus($rows), "{$status} at {$now}");
                $this->getJson('/api/activities/counts')->assertJsonPath("data.{$status}", $status === $expected ? 1 : 0);
            }

            $this->assertSame([[$open->id, $expected]], $this->idsAndStatus($this->getJson('/api/activities?status=open')->json('data')));
            $this->assertSame([[$done->id, 'done']], $this->idsAndStatus($this->getJson('/api/activities?status=done')->json('data')));
            $this->getJson('/api/reports/dashboard')->assertJsonPath('data.overdue_activities', $expected === 'overdue' ? 1 : 0);
        }
    }

    #[Test]
    public function open_work_comes_first_by_due_date_then_finished_work_newest_first(): void
    {
        $company = $this->company();
        $doneEarlier = $this->activity($company, ['completed_at' => now()->subDays(2)]);
        $later = $this->activity($company, ['due_at' => now()->addDays(5)]);
        $doneLater = $this->activity($company, ['completed_at' => now()->subDay()]);
        $sooner = $this->activity($company, ['due_at' => now()->addDay()]);

        $this->as($this->rep)->getJson('/api/activities')
            ->assertJsonPath('data.*.id', [$sooner->id, $later->id, $doneLater->id, $doneEarlier->id]);
    }

    #[Test]
    public function the_list_can_be_filtered(): void
    {
        $deal = $this->deal();
        $activity = $this->activity($deal->company, ['type' => 'meeting', 'deal_id' => $deal->id]);
        $this->activity($this->company($this->colleague));
        $this->as($this->manager);

        foreach (['type=meeting', "company_id={$deal->company_id}", "deal_id={$deal->id}", "user_id={$this->rep->id}"] as $query) {
            $this->getJson("/api/activities?{$query}")->assertOk()->assertJsonPath('data.*.id', [$activity->id]);
        }
    }

    #[Test]
    public function a_finished_activity_is_locked_until_it_is_reopened(): void
    {
        $this->freezeSecond();
        $activity = $this->activity();
        $url = "/api/activities/{$activity->id}";
        $this->as($this->rep);

        $this->postJson("{$url}/complete", ['outcome' => 'They want a sample'])->assertOk()
            ->assertJsonPath('data.status', 'done')
            ->assertJsonPath('data.outcome', 'They want a sample')
            ->assertJsonPath('data.completed_at', now()->toIso8601String());

        $before = $this->snapshot();
        $this->putJson($url, self::BODY)->assertConflict();
        $this->postJson("{$url}/complete", ['outcome' => 'Something else'])->assertConflict();
        $this->assertSame($before, $this->snapshot());

        $this->postJson("{$url}/reopen")->assertOk()->assertJsonPath('data.status', 'upcoming')->assertJsonPath('data.completed_at', null);
        $this->putJson($url, self::BODY)->assertOk();
    }

    #[Test]
    public function an_activity_can_be_completed_without_an_outcome(): void
    {
        $this->as($this->rep)->postJson("/api/activities/{$this->activity()->id}/complete")
            ->assertOk()->assertJsonPath('data.outcome', null)->assertJsonPath('data.status', 'done');
    }

    #[Test]
    public function a_reopened_activity_goes_to_the_companys_current_owner(): void
    {
        $activity = $this->activity($this->company($this->rep), ['completed_at' => now()]);
        Company::whereKey($activity->company_id)->update(['owner_id' => $this->colleague->id]);

        $this->as($this->manager)->postJson("/api/activities/{$activity->id}/reopen")
            ->assertOk()->assertJsonPath('data.assignee.id', $this->colleague->id);
    }

    private function idsAndStatus(array $rows): array
    {
        return array_map(fn (array $row) => [$row['id'], $row['status']], $rows);
    }
}
