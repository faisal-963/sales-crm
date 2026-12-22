<?php

namespace App\Http\Requests\Setup;

use App\Models\Stage;
use Illuminate\Foundation\Http\FormRequest;

class StageRequest extends FormRequest
{
    public function rules(): array
    {
        /** @var Stage|null $stage */
        $stage = $this->route('stage');
        $rules = ['name' => ['required', 'string', 'max:40']];

        // Won is always 100% and lost 0%: only their names can change.
        return $stage && ! $stage->isOpen() ? $rules : $rules + [
            'probability' => ['required', 'integer', 'between:0,100'],
            'on_quote_sent' => ['sometimes', 'boolean'],
        ];
    }
}
