<?php

namespace App\Policies;

use App\Models\Quote;
use App\Models\User;

class QuotePolicy
{
    /** Approve or reject: the discount must be within your own limit, and you cannot decide on your own request. */
    public function approve(User $user, Quote $quote): bool
    {
        return ! $user->isRep()
            && $quote->discount_bp <= $user->role->discountLimit()
            && $quote->submitted_by !== $user->id;
    }
}
