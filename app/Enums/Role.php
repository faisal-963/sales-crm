<?php

namespace App\Enums;

use App\Support\Setup;

enum Role: string
{
    case Admin = 'admin';
    case Manager = 'manager';
    case Rep = 'rep';

    /** The largest quote discount this role may give without someone else's approval, in basis points. */
    public function discountLimit(): int
    {
        return (int) round(app(Setup::class)->setting("discount_limits.{$this->value}") * 100);
    }
}
