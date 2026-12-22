<?php

namespace App\Http\Resources;

use App\Models\Activity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Activity */
class ActivityResource extends JsonResource
{
    public const RELATIONS = ['assignee:id,name', 'company:id,name', 'deal:id,title'];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'subject' => $this->subject,
            'notes' => $this->notes,
            'outcome' => $this->outcome,
            'due_at' => $this->due_at->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'status' => $this->status(),
            'assignee' => UserResource::ref($this->assignee),
            'company' => $this->company->only(['id', 'name']),
            'deal' => $this->deal?->only(['id', 'title']),
        ];
    }
}
