<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ActivityRequest;
use App\Http\Resources\ActivityResource;
use App\Models\Activity;
use App\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ActivityController extends Controller
{
    private const STATUSES = ['overdue', 'today', 'upcoming', 'open', 'done'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $status = $this->filter($request, 'status');

        $activities = Activity::query()
            ->visibleTo($request->user())
            ->with(ActivityResource::RELATIONS)
            ->when(in_array($status, self::STATUSES, true), fn ($q) => $q->withStatus($status))
            ->when($this->filter($request, 'type'), fn ($q, $type) => $q->where('type', $type))
            ->when($this->filter($request, 'company_id'), fn ($q, $id) => $q->where('company_id', $id))
            ->when($this->filter($request, 'deal_id'), fn ($q, $id) => $q->where('deal_id', $id))
            ->when($this->filter($request, 'user_id'), fn ($q, $id) => $q->where('user_id', $id))
            // Open work first, most urgent on top; then what was done, newest first.
            ->orderByRaw('completed_at IS NOT NULL')->orderByDesc('completed_at')->orderBy('due_at')->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        return ActivityResource::collection($activities);
    }

    public function counts(Request $request): JsonResponse
    {
        $counts = collect(['overdue', 'today', 'upcoming'])->mapWithKeys(fn (string $status) => [
            $status => Activity::query()->visibleTo($request->user())->withStatus($status)->count(),
        ]);

        return response()->json(['data' => $counts]);
    }

    public function store(ActivityRequest $request): JsonResponse
    {
        $company = Company::findOrFail($request->validated('company_id'));
        $activity = $company->activities()->create($request->activityData() + ['user_id' => $company->owner_id]);

        return $this->resource($activity)->response()->setStatusCode(201);
    }

    public function update(ActivityRequest $request, Activity $activity): ActivityResource
    {
        $this->assertOpen($activity);
        $activity->update($request->activityData());

        return $this->resource($activity);
    }

    public function complete(Request $request, Activity $activity): ActivityResource
    {
        $data = $request->validate(['outcome' => ['nullable', 'string', 'max:5000']]);

        $this->assertOpen($activity);
        $activity->update(['completed_at' => now(), 'outcome' => $data['outcome'] ?? null]);

        return $this->resource($activity);
    }

    public function reopen(Activity $activity): ActivityResource
    {
        // Back on the list of whoever looks after the company now.
        $activity->update(['completed_at' => null, 'user_id' => $activity->company()->value('owner_id')]);

        return $this->resource($activity);
    }

    public function destroy(Activity $activity): Response
    {
        $activity->delete();

        return response()->noContent();
    }

    private function assertOpen(Activity $activity): void
    {
        if ($activity->completed_at) {
            throw new ConflictException(__('messages.activities.done'));
        }
    }

    private function resource(Activity $activity): ActivityResource
    {
        return new ActivityResource($activity->load(ActivityResource::RELATIONS));
    }
}
