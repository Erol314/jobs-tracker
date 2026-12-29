<?php

declare(strict_types=1);

namespace App\Enums;

enum MailStatus: string
{
    /** Claude Code mode: waits until the owner runs the check from Claude Code. */
    case Waiting = 'waiting';
    /** API mode: a ClassifyReply job will sort it. */
    case Queued = 'queued';
    /** About one of the active applications. */
    case Classified = 'classified';
    /** About none of them (newsletter, job alert, marketing…). */
    case Unrelated = 'unrelated';
    case Failed = 'failed';
}
