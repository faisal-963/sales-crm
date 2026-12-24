<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** How much one person should sell in one month. */
#[Fillable(['user_id', 'month', 'amount'])]
class SalesTarget extends Model
{
    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }
}
