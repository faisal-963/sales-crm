<?php

namespace App\Services\Reports;

use App\Models\Company;
use App\Models\Deal;
use App\Models\QuoteItem;
use App\Models\Stage;
use App\Models\User;
use App\Services\Targets\TargetService;
use App\Support\Money;
use App\Support\Setup;
use Illuminate\Support\Collection;

/** The reports of the Reports page: one public method each, always limited to what the viewer may see. */
class SalesAnalysis
{
    /** Months in the forecast, the current one included. */
    private const FORECAST_MONTHS = 6;

    /** "Slow" is this many times the usual time in a stage, and never less than a week. */
    private const SLOW = 1.5;

    private const SLOW_DAYS = 7;

    public function __construct(private readonly Setup $setup, private readonly TargetService $targets) {}

    /** What the open deals should bring in, by the month they are expected to close. */
    public function forecast(User $viewer): array
    {
        $month = now()->startOfMonth();
        $months = collect(range(0, self::FORECAST_MONTHS - 1))->map(fn (int $i) => $month->copy()->addMonths($i)->format('Y-m'));

        $deals = Deal::query()->visibleTo($viewer)->open()->get(['id', 'stage', 'value', 'expected_close_date'])
            ->groupBy(fn (Deal $deal) => match (true) {
                $deal->expected_close_date === null => 'undated',
                $deal->isOverdue() => 'late',
                $deal->expected_close_date->format('Y-m') > $months->last() => 'later',
                default => $deal->expected_close_date->format('Y-m'),
            });

        $sums = fn (string $group) => [
            'count' => $deals->get($group, collect())->count(),
            'value' => Money::format((int) $deals->get($group, collect())->sum('value')),
            'weighted' => Money::format((int) $deals->get($group, collect())->sum(fn (Deal $deal) => $deal->weightedValue())),
        ];

        return [
            'this_month' => $this->targets->month($viewer, $months->first())['team'],
            'months' => $months->map(fn (string $name) => ['month' => $name] + $sums($name))->all(),
            'late' => $sums('late'),
            'later' => $sums('later'),
            'undated' => $sums('undated'),
        ];
    }

    /** Why deals of the last year were lost, and in which stage. */
    public function losses(User $viewer): array
    {
        $lost = Deal::query()->visibleTo($viewer)->where('stage', Stage::LOST)->where('closed_at', '>=', now()->subYear())
            ->with(['stageChanges' => fn ($query) => $query->where('to_stage', Stage::LOST)])
            ->get(['id', 'value', 'lost_reason']);

        // People write the reason themselves: capitals and a full stop at the end do not make another reason.
        $reasons = $lost->groupBy(fn (Deal $deal) => mb_strtolower(rtrim(trim((string) $deal->lost_reason), '.')))
            ->map(fn (Collection $deals) => ['reason' => rtrim(trim((string) $deals->first()->lost_reason), '.')] + $this->sum($deals));

        $stages = $lost->countBy(fn (Deal $deal) => $deal->stageChanges->last()?->from_stage);

        return [
            'total' => $this->sum($lost),
            'won_count' => $this->won($viewer)->where('closed_at', '>=', now()->subYear())->count(),
            'reasons' => $reasons->sortByDesc(fn (array $row) => [$row['count'], (float) $row['value']])->values()->all(),
            'stages' => $this->setup->openStages()->map(fn (Stage $stage) => ['key' => $stage->key, 'count' => $stages->get($stage->key, 0)])->all(),
        ];
    }

    /** How long deals stay in each stage, and which open ones are slower than usual. */
    public function stageTimes(User $viewer): array
    {
        $deals = Deal::query()->visibleTo($viewer)
            ->where(fn ($query) => $query->whereNull('closed_at')->orWhere('closed_at', '>=', now()->subYear()))
            ->with(['stageChanges', 'company:id,name'])->get();

        $days = []; // stage => the days of every deal that has left it
        foreach ($deals as $deal) {
            foreach ($deal->stageChanges->sliding(2) as $pair) {
                [$entered, $left] = $pair->values()->all();
                $days[$entered->to_stage][] = $entered->created_at->diffInDays($left->created_at);
            }
        }
        $average = array_map(fn (array $list) => round(array_sum($list) / count($list), 1), $days);

        $since = fn (Deal $deal) => (int) ($deal->stageChanges->last()?->created_at ?? $deal->created_at)->diffInDays(now());
        $open = $deals->filter(fn (Deal $deal) => $deal->isOpen());
        $slow = $open->filter(fn (Deal $deal) => $since($deal) > max(self::SLOW_DAYS, self::SLOW * ($average[$deal->stage] ?? 0)));

        return [
            'stages' => $this->setup->openStages()->map(fn (Stage $stage) => [
                'key' => $stage->key,
                'average_days' => $average[$stage->key] ?? null,
                'open_deals' => $open->where('stage', $stage->key)->count(),
            ])->all(),
            'slow' => $slow->sortByDesc($since)->take(20)->map(fn (Deal $deal) => [
                'id' => $deal->id,
                'title' => $deal->title,
                'company' => $deal->company->name,
                'stage' => $deal->stage,
                'days' => $since($deal),
                'value' => Money::format($deal->value),
            ])->values()->all(),
        ];
    }

    /** The clients and the products that brought in most in the last year. */
    public function best(User $viewer): array
    {
        $deals = $this->won($viewer)->where('closed_at', '>=', now()->subYear());

        $clients = (clone $deals)->selectRaw('company_id, COUNT(*) as deals_count, SUM(value) as total')
            ->groupBy('company_id')->orderByDesc('total')->limit(10)->toBase()->get();
        $names = Company::whereKey($clients->pluck('company_id'))->pluck('name', 'id');

        // Only an accepted quote says what was sold; a deal won without one has no products.
        $products = QuoteItem::query()
            ->whereHas('quote', fn ($quote) => $quote->where('status', 'accepted')->whereIn('deal_id', (clone $deals)->select('id')))
            ->selectRaw('description, SUM(quantity) as quantity, SUM(line_total) as total')
            ->groupBy('description')->orderByDesc('total')->limit(10)->toBase()->get();

        return [
            'total' => Money::format((int) $deals->sum('value')),
            'clients' => $clients->map(fn (object $row) => [
                'id' => $row->company_id, 'name' => $names[$row->company_id], 'count' => (int) $row->deals_count, 'value' => Money::format((int) $row->total),
            ])->all(),
            'products' => $products->map(fn (object $row) => [
                'name' => $row->description, 'quantity' => (int) $row->quantity, 'value' => Money::format((int) $row->total),
            ])->all(),
        ];
    }

    private function won(User $viewer)
    {
        return Deal::query()->visibleTo($viewer)->where('stage', Stage::WON);
    }

    /** @param  Collection<int, Deal>  $deals */
    private function sum(Collection $deals): array
    {
        return ['count' => $deals->count(), 'value' => Money::format((int) $deals->sum('value'))];
    }
}
