<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'role', 'manager_id', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory;

    /** Same defaults as the columns, so a new user behaves correctly before it is reloaded. */
    protected $attributes = ['role' => 'rep', 'is_active' => true];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
        ];
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(self::class, 'manager_id');
    }

    public function companies(): HasMany
    {
        return $this->hasMany(Company::class, 'owner_id');
    }

    /** Whether anything in the CRM carries this person's name. */
    public function hasRecords(): bool
    {
        return $this->companies()->exists()
            || $this->reports()->exists()
            || Deal::where('owner_id', $this->id)->exists()
            || Activity::where('user_id', $this->id)->exists()
            || DealStageChange::where('user_id', $this->id)->exists()
            || Quote::whereAny(['created_by', 'submitted_by', 'approved_by'], $this->id)->exists();
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isRep(): bool
    {
        return $this->role === Role::Rep;
    }

    /**
     * The access rule of the whole app: whose companies this user may see.
     * Everyone for an admin, self and direct reports for a manager, only self for a rep.
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        if ($viewer->isAdmin()) {
            return;
        }

        $query->where(function (Builder $query) use ($viewer) {
            $query->whereKey($viewer->id);

            if ($viewer->role === Role::Manager) {
                $query->orWhere('manager_id', $viewer->id);
            }
        });
    }

    /** Active users this user may make the owner of a company. */
    public function assignableOwners(): Builder
    {
        return self::query()->visibleTo($this)->where('is_active', true)->orderBy('name');
    }
}
