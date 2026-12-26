<?php

namespace App\Enums;

enum ClosedReason: string
{
    case Hired = 'hired';
    case OfferDeclined = 'offer_declined';
    case Rejected = 'rejected';
    case Ghosted = 'ghosted';
    case Withdrawn = 'withdrawn';
    case PostingClosed = 'posting_closed';
    case NotInterested = 'not_interested';
}
