<?php

namespace App\Models;

use App\Models\Concerns\IsSetup;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A field the admin added to clients, contacts or deals. The values are in the "custom" column of the record. */
#[Fillable(['entity', 'key', 'name', 'type', 'options', 'required', 'from_template', 'position'])]
class CustomField extends Model
{
    use IsSetup;

    public const ENTITIES = ['company' => Company::class, 'contact' => Contact::class, 'deal' => Deal::class];

    public const TYPES = ['text', 'number', 'date', 'choice', 'yes_no'];

    protected $attributes = ['required' => false, 'from_template' => false];

    protected function casts(): array
    {
        return [
            'name' => 'json:unicode', 'options' => 'json:unicode',
            'required' => 'boolean', 'from_template' => 'boolean', 'position' => 'integer',
        ];
    }

    /** The records in which this field has a value. */
    public function records(): Builder
    {
        return self::ENTITIES[$this->entity]::query()->whereNotNull("custom->{$this->key}");
    }
}
