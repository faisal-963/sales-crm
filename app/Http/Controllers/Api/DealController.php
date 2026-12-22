<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\DealRequest;
use App\Http\Requests\MoveDealRequest;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\DealResource;
use App\Http\Resources\QuoteResource;
use App\Models\Company;
use App\Models\Deal;
use App\Models\Stage;
use App\Services\Deals\DealService;
use App\Support\Money;
use App\Support\Setup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DealController extends Controller
{
    public function __construct(private readonly DealService $deals) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $deals = $this->filtered($request)
            ->when($this->filter($request, 'stage'), fn ($q, $stage) => $q->where('stage', $stage))
            ->when($request->boolean('open'), fn ($q) => $q->open())
            ->when($this->filter($request, 'company_id'), fn ($q, $id) => $q->where('company_id', $id))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return DealResource::collection($deals);
    }

    /** The kanban: every open deal by stage, plus deals closed recently. */
    public function board(Request $request, Setup $setup): JsonResponse
    {
        $byStage = $this->filtered($request)
            ->where(fn (Builder $q) => $q->open()->orWhere('closed_at', '>=', now()->subDays(config('crm.board_closed_days'))))
            ->orderByRaw('expected_close_date IS NULL')->orderBy('expected_close_date')->orderBy('id')
            ->get()
            ->groupBy('stage');

        $stages = $setup->stages()->map(function (Stage $stage) use ($byStage) {
            $deals = $byStage->get($stage->key, collect());

            return [
                'key' => $stage->key,
                'probability' => $stage->probability,
                'count' => $deals->count(),
                'total_value' => Money::format((int) $deals->sum('value')),
                'deals' => DealResource::collection($deals),
            ];
        });

        return response()->json(['data' => $stages]);
    }

    public function show(Deal $deal): DealResource
    {
        $deal->load([
            ...DealResource::RELATIONS,
            'stageChanges.user:id,name',
            'quotes' => fn ($q) => $q->with(QuoteResource::RELATIONS),
            'activities' => fn ($q) => $q->with(ActivityResource::RELATIONS),
        ]);

        return new DealResource($deal);
    }

    public function store(DealRequest $request): JsonResponse
    {
        $company = Company::findOrFail($request->validated('company_id'));
        $deal = $this->deals->create($company, $request->dealData(), $request->user());

        return $this->resource($deal)->response()->setStatusCode(201);
    }

    public function update(DealRequest $request, Deal $deal): DealResource
    {
        return $this->resource($this->deals->update($deal, $request->dealData()));
    }

    public function move(MoveDealRequest $request, Deal $deal): DealResource
    {
        return $this->resource(
            $this->deals->move($deal, $request->stage(), $request->user(), $request->validated('lost_reason'))
        );
    }

    public function destroy(Deal $deal): Response
    {
        // Won and lost deals are the basis of the reports; removing one would rewrite past results.
        if (! $deal->isOpen()) {
            throw new ConflictException(__('messages.deals.closed_delete'));
        }

        if ($deal->quotes()->exists()) {
            throw new ConflictException(__('messages.deals.has_quotes'));
        }

        $deal->delete();

        return response()->noContent();
    }

    /** What the list and the board have in common. */
    private function filtered(Request $request): Builder
    {
        $search = $this->filter($request, 'search');

        return Deal::query()
            ->visibleTo($request->user())
            ->with(DealResource::RELATIONS)
            ->when($search !== null, fn ($q) => $q->search($search))
            ->when($this->filter($request, 'owner_id'), fn ($q, $id) => $q->where('owner_id', $id));
    }

    private function resource(Deal $deal): DealResource
    {
        return new DealResource(Deal::with(DealResource::RELATIONS)->findOrFail($deal->id));
    }
}
