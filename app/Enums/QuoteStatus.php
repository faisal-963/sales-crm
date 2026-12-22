<?php

namespace App\Enums;

/** draft → (pending_approval →) approved → sent → accepted | declined */
enum QuoteStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Declined = 'declined';

    public function isFinal(): bool
    {
        return in_array($this, [self::Accepted, self::Declined], true);
    }
}
