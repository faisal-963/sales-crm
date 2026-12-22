<?php

namespace App\Models;

use App\Models\Concerns\HasCustomFields;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'type', 'industry', 'email', 'phone', 'website', 'city', 'notes', 'owner_id', 'custom'])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasCustomFields, HasFactory;

    public const ENTITY = 'company';

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function openDeals(): HasMany
    {
        return $this->deals()->open();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        if (! $viewer->isAdmin()) {
            $query->whereIn('owner_id', User::query()->visibleTo($viewer)->select('id'));
        }
    }

    /** The figures CompanyResource shows. */
    public function scopeWithFigures(Builder $query): void
    {
        $query->with('owner:id,name')
            ->withCount(['contacts', 'openDeals'])
            ->withSum('openDeals as open_deals_value', 'value');
    }
}
