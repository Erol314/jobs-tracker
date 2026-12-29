<?php

declare(strict_types=1);

namespace App\Enums;

enum AssessmentMode: string
{
    /** The queue worker calls the Claude API with the stored key. */
    case Api = 'api';

    /** Jobs wait until the owner runs the check from Claude Code with their own subscription. */
    case ClaudeCode = 'claude_code';
}
