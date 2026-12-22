<?php

namespace App\Http\Requests\Setup;

use App\Models\CustomField;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FieldRequest extends FormRequest
{
    public function rules(): array
    {
        /** @var CustomField|null $field */
        $field = $this->route('field');

        $rules = [
            'name' => ['required', 'string', 'max:60'],
            'required' => ['sometimes', 'boolean'],
            'options' => [Rule::requiredIf(($field->type ?? $this->input('type')) === 'choice'), 'array', 'max:50'],
            'options.*.key' => ['nullable', 'string', 'max:40'], // absent for a new option
            'options.*.name' => ['required', 'string', 'max:60', 'distinct'],
        ];

        // Where a field belongs and what it holds are fixed: the stored values depend on them.
        return $field ? $rules : $rules + [
            'entity' => ['required', Rule::in(array_keys(CustomField::ENTITIES))],
            'type' => ['required', Rule::in(CustomField::TYPES)],
        ];
    }
}
