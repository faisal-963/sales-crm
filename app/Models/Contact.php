<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasCustomFields;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['company_id', 'name', 'job_title', 'email', 'phone', 'custom'])]
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use BelongsToCompany, HasCustomFields, HasFactory;

    public const ENTITY = 'contact';
}
