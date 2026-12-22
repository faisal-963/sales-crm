<?php

namespace App\Http\Resources;

use App\Models\Company;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Company (loaded with the withFigures() scope) */
class CompanyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'industry' => $this->industry,
            'email' => $this->email,
            'phone' => $this->phone,
            'website' => $this->website,
            'city' => $this->city,
            'notes' => $this->notes,
            'custom' => $this->customValues(),
            'owner' => UserResource::ref($this->owner),
            'contacts_count' => (int) $this->contacts_count,
            'open_deals_count' => (int) $this->open_deals_count,
            'open_deals_value' => Money::format((int) $this->open_deals_value),
            'created_at' => $this->created_at->toIso8601String(),
            'contacts' => ContactResource::collection($this->whenLoaded('contacts')),
            'deals' => DealResource::collection($this->whenLoaded('deals')),
        ];
    }
}
