<?php

declare(strict_types=1);

namespace App\Enums;

enum AssessmentStatus: string
{
    case Queued = 'queued';

    /** Waiting for Claude Code (assessment mode claude_code). */
    case Waiting = 'waiting';
    case Done = 'done';
    case Failed = 'failed';
}
