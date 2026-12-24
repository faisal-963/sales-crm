<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Rules\VisibleRecord;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

class TargetRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'month' => ['required', 'date_format:Y-m'],
            'targets' => ['required', 'array', 'max:500'],
            'targets.*.user_id' => ['required', 'integer', 'distinct', new VisibleRecord(User::class, $this->user())],
            'targets.*.amount' => ['nullable', 'decimal:0,2', 'min:0', 'max:1000000000'], // empty: no target
        ];
    }

    /** @return array<int, int> user id => amount in minor units */
    public function amounts(): array
    {
        return collect($this->validated('targets'))
            ->mapWithKeys(fn (array $row) => [$row['user_id'] => Money::toMinor($row['amount'] ?? 0)])
            ->all();
    }
}
