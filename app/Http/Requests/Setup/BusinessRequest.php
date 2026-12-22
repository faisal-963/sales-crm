<?php

namespace App\Http\Requests\Setup;

use Illuminate\Foundation\Http\FormRequest;

class BusinessRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'seller_name' => ['required', 'string', 'max:120'],
            'seller_details' => ['nullable', 'string', 'max:255'],
            'currency' => ['nullable', 'string', 'max:8'],
            'discount_rep' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'discount_manager' => ['required', 'numeric', 'decimal:0,2', 'between:0,100', 'gte:discount_rep'],
        ];
    }
}
