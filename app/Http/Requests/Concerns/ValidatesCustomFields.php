<?php

namespace App\Http\Requests\Concerns;

use App\Models\CustomField;
use App\Support\Setup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The fields an admin added, in the forms of clients, contacts and deals. They arrive as custom: { key: value }.
 *
 * @mixin FormRequest
 */
trait ValidatesCustomFields
{
    /** @param  Model|null  $record  the record being edited; fields left out of the request then keep their value */
    protected function customRules(string $entity, ?Model $record): array
    {
        $rules = ['custom' => ['sometimes', 'array']];

        foreach (app(Setup::class)->fields($entity) as $field) {
            $rules["custom.{$field->key}"] = [
                ...($record ? ['sometimes'] : []),
                $field->required ? 'required' : 'nullable',
                ...match ($field->type) {
                    'text' => ['string', 'max:1000'],
                    'number' => ['numeric', 'between:-999999999999,999999999999'],
                    'date' => ['date_format:Y-m-d'],
                    'yes_no' => ['boolean'],
                    // An option that was removed later stays valid on the records that already have it.
                    'choice' => [Rule::in([...array_column($field->options, 'key'), $record?->custom[$field->key] ?? null])],
                },
            ];
        }

        return $rules;
    }

    /** Messages name the field by its own name instead of "custom.file_number". */
    public function attributes(): array
    {
        $names = [];
        foreach (array_keys(CustomField::ENTITIES) as $entity) {
            foreach (app(Setup::class)->fields($entity) as $field) {
                $names["custom.{$field->key}"] = $field->text();
            }
        }

        return $names;
    }

    /** The validated data, with "custom" ready to store: old values kept, empty ones dropped. */
    protected function withCustom(array $data, string $entity, ?Model $record): array
    {
        $values = $record?->custom ?? [];

        foreach (app(Setup::class)->fields($entity) as $field) {
            if (! array_key_exists($field->key, $data['custom'] ?? [])) {
                continue;
            }
            $value = $data['custom'][$field->key];
            $values[$field->key] = match (true) {
                $value === null => null,
                $field->type === 'number' => $value + 0,
                $field->type === 'yes_no' => (bool) $value,
                default => $value,
            };
        }

        return ['custom' => array_filter($values, fn ($value) => $value !== null) ?: null] + $data;
    }
}
