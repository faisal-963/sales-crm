<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique(Product::class)->ignore($this->route('product'))],
            'unit_price' => ['required', 'decimal:0,2', 'min:0', 'max:1000000'], // the same limit as in a quote
        ];
    }

    public function productData(): array
    {
        return ['name' => $this->validated('name'), 'unit_price' => Money::toMinor($this->validated('unit_price'))];
    }
}
