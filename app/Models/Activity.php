<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['company_id', 'deal_id', 'user_id', 'type', 'subject', 'notes', 'outcome', 'due_at', 'completed_at'])]
class Activity extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    /** overdue (due time has passed), today (still to come today), upcoming or done. */
    public function status(): string
    {
        return match (true) {
            $this->completed_at !== null => 'done',
            // Whole seconds, like the database: otherwise the filter and this field disagree for up to a second.
            $this->due_at->lt(now()->startOfSecond()) => 'overdue',
            $this->due_at->isToday() => 'today',
            default => 'upcoming',
        };
    }

    /** The same definitions as status(), as a query. "open" is everything not done. */
    public function scopeWithStatus(Builder $query, string $status): void
    {
        match ($status) {
            'done' => $query->whereNotNull('completed_at'),
            'open' => $query->whereNull('completed_at'),
            'overdue' => $query->whereNull('completed_at')->where('due_at', '<', now()),
            'today' => $query->whereNull('completed_at')->whereBetween('due_at', [now(), today()->endOfDay()]),
            'upcoming' => $query->whereNull('completed_at')->where('due_at', '>', today()->endOfDay()),
        };
    }
}
