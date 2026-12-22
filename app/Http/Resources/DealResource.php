<?php

namespace App\Http\Resources;

use App\Models\Deal;
use App\Models\DealStageChange;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Deal */
class DealResource extends JsonResource
{
    /** Relations every deal needs; load them with with(DealResource::RELATIONS). */
    public const RELATIONS = ['owner:id,name', 'company:id,name', 'contact:id,name'];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'value' => Money::format($this->value),
            'stage' => $this->stage,
            'probability' => $this->probability(),
            'weighted_value' => Money::format($this->weightedValue()),
            'expected_close_date' => $this->expected_close_date?->toDateString(),
            'is_overdue' => $this->isOverdue(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'lost_reason' => $this->lost_reason,
            'custom' => $this->customValues(),
            'owner' => UserResource::ref($this->owner),
            'company' => $this->company->only(['id', 'name']),
            'contact' => $this->contact?->only(['id', 'name']),
            'created_at' => $this->created_at->toIso8601String(),
            'history' => $this->whenLoaded('stageChanges', fn () => $this->stageChanges->map(fn (DealStageChange $change) => [
                'from' => $change->from_stage,
                'to' => $change->to_stage,
                'user' => UserResource::ref($change->user),
                'at' => $change->created_at->toIso8601String(),
            ])),
            'quotes' => QuoteResource::collection($this->whenLoaded('quotes')),
            'activities' => ActivityResource::collection($this->whenLoaded('activities')),
        ];
    }
}
