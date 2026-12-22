<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An id in the request body must belong to a record the user may see. A foreign record gets the
 * same message as a missing one, so ids cannot be probed.
 */
class VisibleRecord implements ValidationRule
{
    /**
     * @param  class-string  $model  a model with a visibleTo() scope
     * @param  int|null  $companyId  also require the record to belong to this company
     */
    public function __construct(
        private readonly string $model,
        private readonly User $user,
        private readonly ?int $companyId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Whole numbers only: "7.6" would be checked as record 7 but stored, rounded, as record 8.
        $exists = (is_int($value) || is_string($value)) && ctype_digit((string) $value) && $this->model::query()
            ->visibleTo($this->user)
            ->when($this->companyId, fn ($query) => $query->where('company_id', $this->companyId))
            ->whereKey((int) $value)
            ->exists();

        if (! $exists) {
            $fail('validation.exists')->translate();
        }
    }
}
