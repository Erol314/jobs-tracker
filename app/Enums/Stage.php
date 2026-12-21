<?php

namespace App\Enums;

enum Stage: string
{
    case Inbox = 'inbox';
    case Shortlisted = 'shortlisted';
    case Applied = 'applied';
    case InProcess = 'in_process';
    case Offer = 'offer';
    case Closed = 'closed';
}
