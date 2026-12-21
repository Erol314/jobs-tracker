<?php

namespace App\Enums;

enum AssessmentStatus: string
{
    case Queued = 'queued';
    case Done = 'done';
    case Failed = 'failed';
}
