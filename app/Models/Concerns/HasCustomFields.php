<?php

namespace App\Models\Concerns;

use App\Support\Setup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * For records with a "custom" column. ENTITY is the record's name in CustomField::ENTITIES.
 *
 * @mixin Model
 */
trait HasCustomFields
{
    protected function initializeHasCustomFields(): void
    {
        $this->mergeCasts(['custom' => 'json:unicode']);
    }

    /** { field key: value } for the fields that exist now; null where nothing was entered. */
    public function customValues(): object
    {
        $keys = app(Setup::class)->fields(self::ENTITY)->pluck('key');

        return (object) $keys->mapWithKeys(fn (string $key) => [$key => $this->custom[$key] ?? null])->all();
    }

    /** For use inside a search: also find records by what is written in their custom fields. */
    public function scopeOrWhereCustom(Builder $query, string $term): void
    {
        foreach (app(Setup::class)->fields(self::ENTITY)->whereIn('type', ['text', 'number']) as $field) {
            // MySQL compares text inside JSON case-sensitively, so both sides are lowered.
            $column = $query->getQuery()->getGrammar()->wrap("custom->{$field->key}");
            $query->orWhereRaw("lower({$column}) like lower(?)", ["%{$term}%"]);
        }
    }
}
