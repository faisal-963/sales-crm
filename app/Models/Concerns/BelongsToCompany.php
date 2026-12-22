<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** For records that live under a company and inherit its visibility: contacts, deals, activities, quotes. */
trait BelongsToCompany
{
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        if (! $viewer->isAdmin()) {
            $query->whereIn($this->qualifyColumn('company_id'), Company::query()->visibleTo($viewer)->select('id'));
        }
    }
}
