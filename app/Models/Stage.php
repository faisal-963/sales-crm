<?php

namespace App\Models;

use App\Models\Concerns\IsSetup;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A step of the pipeline. A deal stores the key. The admin decides on the open stages; "won" and "lost"
 * always exist, because reports, reopening and quotes depend on them, but they can be renamed.
 */
#[Fillable(['key', 'name', 'probability', 'on_quote_sent', 'position'])]
class Stage extends Model
{
    use IsSetup, SoftDeletes;

    public const WON = 'won';

    public const LOST = 'lost';

    public const CLOSED = [self::WON, self::LOST];

    protected $attributes = ['on_quote_sent' => false];

    protected function casts(): array
    {
        return ['name' => 'json:unicode', 'probability' => 'integer', 'on_quote_sent' => 'boolean', 'position' => 'integer'];
    }

    public function isOpen(): bool
    {
        return ! in_array($this->key, self::CLOSED, true);
    }
}
