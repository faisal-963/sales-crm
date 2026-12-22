<?php

namespace App\Models;

use App\Enums\QuoteStatus;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'number', 'company_id', 'deal_id', 'status', 'discount_bp', 'tax_bp', 'subtotal', 'discount_amount', 'net',
    'tax_amount', 'total', 'valid_until', 'notes', 'rejection_reason', 'created_by', 'submitted_by',
    'approved_by', 'approved_at', 'sent_at',
])]
class Quote extends Model
{
    use BelongsToCompany;

    protected $attributes = ['status' => 'draft'];

    /** Which status each action starts from. */
    private const ACTIONS = [
        'update' => QuoteStatus::Draft,
        'delete' => QuoteStatus::Draft,
        'submit' => QuoteStatus::Draft,
        'approve' => QuoteStatus::PendingApproval, // and reject
        'send' => QuoteStatus::Approved,
        'close' => QuoteStatus::Sent, // accept or decline
    ];

    protected function casts(): array
    {
        return [
            'status' => QuoteStatus::class,
            'discount_bp' => 'integer', 'tax_bp' => 'integer',
            'subtotal' => 'integer', 'discount_amount' => 'integer', 'net' => 'integer',
            'tax_amount' => 'integer', 'total' => 'integer',
            'valid_until' => 'date', 'approved_at' => 'datetime', 'sent_at' => 'datetime',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class)->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Whether the quote's state permits an action. Who may do it is QuotePolicy's job. */
    public function allows(string $action): bool
    {
        return $this->status === self::ACTIONS[$action]
            && ($action === 'delete' || $this->deal->isOpen());
    }

    public function isExpired(): bool
    {
        return ! $this->status->isFinal() && $this->valid_until?->lt(today());
    }

    /** Pending quotes the user may approve: within their limit and not submitted by themselves. */
    public function scopeAwaiting(Builder $query, User $user): void
    {
        $query->visibleTo($user)
            ->where('status', QuoteStatus::PendingApproval)
            ->where('discount_bp', '<=', $user->role->discountLimit())
            ->where('submitted_by', '!=', $user->id)
            ->whereHas('deal', fn (Builder $q) => $q->open());
    }
}
