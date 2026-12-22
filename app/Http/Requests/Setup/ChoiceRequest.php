<?php

namespace App\Http\Requests\Setup;

use App\Models\Choice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChoiceRequest extends FormRequest
{
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:40']]
            + ($this->route('choice') ? [] : ['list' => ['required', Rule::in(array_keys(Choice::LISTS))]]);
    }
}
