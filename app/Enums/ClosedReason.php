<?php

namespace App\Enums;

enum ClosedReason: string
{
    case Rejected = 'rejected';
    case Ghosted = 'ghosted';
    case Withdrawn = 'withdrawn';
    case PostingClosed = 'posting_closed';
    case NotInterested = 'not_interested';
}
