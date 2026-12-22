<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasCustomFields;
use App\Support\Setup;
use Database\Factories\DealFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['company_id', 'contact_id', 'owner_id', 'title', 'value', 'stage', 'expected_close_date', 'closed_at', 'lost_reason', 'custom'])]
class Deal extends Model
{
    /** @use HasFactory<DealFactory> */
    use BelongsToCompany, HasCustomFields, HasFactory;

    public const ENTITY = 'deal';

    protected $attributes = ['value' => 0];

    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'expected_close_date' => 'date',
            'closed_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function stageChanges(): HasMany
    {
        return $this->hasMany(DealStageChange::class)->orderBy('id');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class)->latest('id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)->orderByRaw('completed_at IS NOT NULL')->orderBy('due_at');
    }

    public function isOpen(): bool
    {
        return ! in_array($this->stage, Stage::CLOSED, true);
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->expected_close_date?->lt(today());
    }

    /** The chance to win, in percent, that goes with the stage. */
    public function probability(): int
    {
        return app(Setup::class)->stage($this->stage)->probability;
    }

    /** Value × probability of the current stage, in minor units. */
    public function weightedValue(): int
    {
        return intdiv($this->value * $this->probability() + 50, 100);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNotIn('stage', Stage::CLOSED);
    }

    public function scopeSearch(Builder $query, string $term): void
    {
        $query->where(fn (Builder $q) => $q
            ->where('title', 'like', "%{$term}%")
            ->orWhereHas('company', fn (Builder $q) => $q->where('name', 'like', "%{$term}%"))
            ->orWhereCustom($term));
    }
}
