<?php

namespace App\Services\Targets;

use App\Models\Deal;
use App\Models\SalesTarget;
use App\Models\Stage;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Monthly targets next to what was really sold, credited by deal owner like the team report. */
class TargetService
{
    /** @param  string  $month  "2026-12" */
    public function month(User $viewer, string $month): array
    {
        $start = Carbon::parse("{$month}-01");
        $users = User::query()->visibleTo($viewer)->orderBy('name')->get(['id', 'name', 'is_active']);
        $targets = SalesTarget::whereIn('user_id', $users->modelKeys())->where('month', $month)->pluck('amount', 'user_id');
        $won = Deal::query()->where('stage', Stage::WON)->whereIn('owner_id', $users->modelKeys())
            ->where('closed_at', '>=', $start)->where('closed_at', '<', $start->copy()->addMonth())
            ->selectRaw('owner_id, SUM(value) as total')->groupBy('owner_id')->toBase()->pluck('total', 'owner_id');

        // Somebody who left still counts in the months they sold in.
        $users = $users->filter(fn (User $user) => $user->is_active || $targets->has($user->id) || $won->has($user->id));

        return [
            'month' => $month,
            'month_passed' => $this->passed($start),
            'team' => $this->progress((int) $targets->sum(), (int) $won->sum()),
            'people' => $users->map(fn (User $user) => [
                'user' => ['id' => $user->id, 'name' => $user->name],
            ] + $this->progress((int) $targets->get($user->id), (int) $won->get($user->id)))->values()->all(),
        ];
    }

    /** @param  array<int, int>  $amounts  user id => amount in minor units; 0 removes the target */
    public function save(string $month, array $amounts): void
    {
        DB::transaction(function () use ($month, $amounts) {
            foreach ($amounts as $userId => $amount) {
                $target = ['user_id' => $userId, 'month' => $month];
                $amount > 0
                    ? SalesTarget::updateOrCreate($target, ['amount' => $amount])
                    : SalesTarget::where($target)->delete();
            }
        });
    }

    private function progress(int $target, int $won): array
    {
        return [
            'target' => $target ? Money::format($target) : null,
            'won' => Money::format($won),
            'percent' => $target ? (int) round($won / $target * 100) : null,
        ];
    }

    /** How much of the month is over, in percent: at half the month, half the target should be sold. */
    private function passed(Carbon $start): int
    {
        return match (true) {
            now()->lt($start) => 0,
            now()->gte($start->copy()->addMonth()) => 100,
            default => (int) round(now()->day / now()->daysInMonth * 100),
        };
    }
}
