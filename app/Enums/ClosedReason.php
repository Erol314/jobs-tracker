<?php

declare(strict_types=1);

namespace App\Enums;

enum ClosedReason: string
{
    case Hired = 'hired';
    case OfferDeclined = 'offer_declined';
    case Rejected = 'rejected';
    case Ghosted = 'ghosted';
    case Withdrawn = 'withdrawn';
    case PostingClosed = 'posting_closed';
    /** The owner found they cannot be hired for it (the check missed it, or the job was let through). */
    case NotEligible = 'not_eligible';
    case NotInterested = 'not_interested';
}
