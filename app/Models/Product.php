<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Something with a fixed price, offered while writing a quote. */
#[Fillable(['name', 'unit_price'])]
class Product extends Model {}
