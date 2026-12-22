<?php

namespace App\Http\Resources;

use App\Models\Quote;
use App\Models\QuoteItem;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Quote */
class QuoteResource extends JsonResource
{
    /** The deal needs its stage: "can" depends on whether the deal is still open. */
    public const RELATIONS = ['deal:id,title,stage', 'company:id,name', 'creator:id,name', 'submitter:id,name', 'approver:id,name'];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status->value,
            'subtotal' => Money::format($this->subtotal),
            'discount_percent' => Money::format($this->discount_bp),
            'discount_amount' => Money::format($this->discount_amount),
            'net' => Money::format($this->net),
            'tax_percent' => Money::format($this->tax_bp),
            'tax_amount' => Money::format($this->tax_amount),
            'total' => Money::format($this->total),
            'valid_until' => $this->valid_until?->toDateString(),
            'is_expired' => $this->isExpired(),
            'notes' => $this->notes,
            'rejection_reason' => $this->rejection_reason,
            'deal' => $this->deal->only(['id', 'title']),
            'company' => $this->company->only(['id', 'name']),
            'created_by' => UserResource::ref($this->creator),
            'submitted_by' => UserResource::ref($this->submitter),
            'approved_by' => UserResource::ref($this->approver),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            // What this user can do right now, so the client never has to repeat the rules.
            'can' => [
                'update' => $this->allows('update'),
                'delete' => $this->allows('delete'),
                'submit' => $this->allows('submit'),
                'approve' => $this->allows('approve') && $request->user()->can('approve', $this->resource),
                'send' => $this->allows('send'),
                'close' => $this->allows('close'),
            ],
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (QuoteItem $item) => [
                'id' => $item->id,
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unit_price' => Money::format($item->unit_price),
                'line_total' => Money::format($item->line_total),
            ])),
        ];
    }
}
