<?php

namespace App\Http\Requests;

use App\Models\Deal;
use App\Rules\VisibleRecord;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

class QuoteRequest extends FormRequest
{
    /** The item limits also keep the largest possible total well inside a 64-bit integer. */
    public function rules(): array
    {
        $rules = [
            'discount_percent' => ['nullable', 'decimal:0,2', 'min:0', 'max:100'],
            'tax_percent' => ['nullable', 'decimal:0,2', 'min:0', 'max:100'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.unit_price' => ['required', 'decimal:0,2', 'min:0', 'max:1000000'],
        ];

        return $this->route('quote')
            ? $rules
            : $rules + ['deal_id' => ['required', new VisibleRecord(Deal::class, $this->user())]];
    }

    /** Prices in cents and percentages in basis points. toMinor() fits both: "12.5" % is 1250. */
    public function quoteData(): array
    {
        return [
            'discount_bp' => Money::toMinor($this->validated('discount_percent') ?? 0),
            'tax_bp' => Money::toMinor($this->validated('tax_percent') ?? 0),
            'valid_until' => $this->validated('valid_until'),
            'notes' => $this->validated('notes'),
            'items' => array_map(fn (array $item) => [
                'description' => $item['description'],
                'quantity' => (int) $item['quantity'],
                'unit_price' => Money::toMinor($item['unit_price']),
            ], $this->validated('items')),
        ];
    }
}
