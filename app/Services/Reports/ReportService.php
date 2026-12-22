<?php

namespace App\Services\Reports;

use App\Models\Activity;
use App\Models\Deal;
use App\Models\Quote;
use App\Models\Stage;
use App\Models\User;
use App\Support\Money;
use App\Support\Setup;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Figures for the dashboard and the team report, always limited to what the viewer may see. */
class ReportService
{
    public function __construct(private readonly Setup $setup) {}

    public function dashboard(User $viewer): array
    {
        $byStage = Deal::query()->visibleTo($viewer)->open()
            ->selectRaw('stage, COUNT(*) as deals_count, SUM(value) as total_value')
            ->groupBy('stage')->toBase()->get()->keyBy('stage');

        $funnel = $this->setup->openStages()->map(fn (Stage $stage) => [
            'key' => $stage->key,
            'count' => (int) ($byStage[$stage->key]->deals_count ?? 0),
            'value' => (int) ($byStage[$stage->key]->total_value ?? 0),
        ]);

        $months = $this->wonByMonth($viewer);
        $recent = $this->closedRecently(Deal::query()->visibleTo($viewer))
            ->selectRaw('stage, COUNT(*) as deals_count')->groupBy('stage')->toBase()->pluck('deals_count', 'stage');

        return [
            'open_deals' => $funnel->sum('count'),
            'open_value' => Money::format($funnel->sum('value')),
            'weighted_value' => Money::format($funnel->sum(
                fn (array $row) => intdiv($row['value'] * $this->setup->stage($row['key'])->probability + 50, 100)
            )),
            'won_this_month' => ['count' => $months->last()['count'], 'value' => $months->last()['value']],
            'win_rate' => $this->winRate((int) $recent->get('won', 0), (int) $recent->get('lost', 0)),
            'overdue_activities' => Activity::query()->visibleTo($viewer)->withStatus('overdue')->count(),
            'quotes_awaiting_me' => Quote::query()->awaiting($viewer)->count(),
            'funnel' => $funnel->map(fn (array $row) => ['value' => Money::format($row['value'])] + $row)->all(),
            'won_by_month' => $months->all(),
        ];
    }

    /** One row per person the viewer manages, credited by deal owner (who made the sale). */
    public function team(User $viewer): array
    {
        $users = User::query()->visibleTo($viewer)->orderBy('name')->get(['id', 'name', 'is_active']);

        $open = Deal::query()->open()->whereIn('owner_id', $users->modelKeys())
            ->selectRaw('owner_id, COUNT(*) as deals_count, SUM(value) as total_value')
            ->groupBy('owner_id')->toBase()->get()->keyBy('owner_id');

        $closed = $this->closedRecently(Deal::query())->whereIn('owner_id', $users->modelKeys())
            ->selectRaw('owner_id, stage, COUNT(*) as deals_count, SUM(value) as total_value')
            ->groupBy('owner_id', 'stage')->toBase()->get()->groupBy('owner_id');

        $overdue = Activity::query()->withStatus('overdue')->whereIn('user_id', $users->modelKeys())
            ->selectRaw('user_id, COUNT(*) as total')->groupBy('user_id')->toBase()->pluck('total', 'user_id');

        return $users->map(function (User $user) use ($open, $closed, $overdue) {
            $results = ($closed[$user->id] ?? collect())->keyBy('stage');
            $won = (int) ($results['won']->deals_count ?? 0);
            $lost = (int) ($results['lost']->deals_count ?? 0);

            return [
                'user' => ['id' => $user->id, 'name' => $user->name],
                'open_deals' => (int) ($open[$user->id]->deals_count ?? 0),
                'open_value' => Money::format((int) ($open[$user->id]->total_value ?? 0)),
                'won_count' => $won,
                'won_value' => Money::format((int) ($results['won']->total_value ?? 0)),
                'lost_count' => $lost,
                'win_rate' => $this->winRate($won, $lost),
                'overdue_activities' => (int) ($overdue[$user->id] ?? 0),
            ];
        })->all();
    }

    /** The last six months including the current one, oldest first, with zeros for quiet months. */
    private function wonByMonth(User $viewer): Collection
    {
        $first = now()->startOfMonth()->subMonths(5);

        // Grouped in PHP: month functions differ between SQLite and MySQL, and this is at most a few hundred rows.
        $deals = Deal::query()->visibleTo($viewer)->where('stage', Stage::WON)
            ->where('closed_at', '>=', $first)->get(['closed_at', 'value'])
            ->groupBy(fn (Deal $deal) => $deal->closed_at->format('Y-m'));

        return collect(range(0, 5))->map(function (int $offset) use ($first, $deals) {
            $month = $first->copy()->addMonths($offset)->format('Y-m');
            $won = $deals->get($month, collect());

            return ['month' => $month, 'count' => $won->count(), 'value' => Money::format((int) $won->sum('value'))];
        });
    }

    private function closedRecently($query)
    {
        return $query->whereIn('stage', Stage::CLOSED)
            ->where('closed_at', '>=', Carbon::now()->subDays(config('crm.report_days')));
    }

    /** "62.5", or null when nothing was closed: 0% would wrongly suggest that everything was lost. */
    private function winRate(int $won, int $lost): ?string
    {
        return $won + $lost === 0 ? null : number_format($won / ($won + $lost) * 100, 1, '.', '');
    }
}
