<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a job is inside its stage: the round of interviews, whether an offer is being negotiated. Not a column of
 * its own, because companies run different processes; the owner picks the step that fits, in any order.
 */
enum Step: string
{
    case Acknowledged = 'acknowledged';
    case Screening = 'screening';
    case TestTask = 'test_task';
    case Technical = 'technical';
    case Final = 'final';
    case References = 'references';
    case Received = 'received';
    case Negotiating = 'negotiating';

    public function stage(): Stage
    {
        return match ($this) {
            self::Acknowledged => Stage::Applied,
            self::Screening, self::TestTask, self::Technical, self::Final, self::References => Stage::Interviewing,
            self::Received, self::Negotiating => Stage::Offer,
        };
    }
}
