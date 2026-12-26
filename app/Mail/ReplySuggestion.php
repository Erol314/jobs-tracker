<?php

namespace App\Mail;

use App\Enums\ClosedReason;
use App\Enums\ReplyCategory;
use App\Enums\Stage;

/** The stage a reply points to, if the job is not there yet. Only a suggestion: the owner accepts it or not. */
final class ReplySuggestion
{
    /** Stages an interview or test-task reply cannot move a job on from. */
    private const PAST_INTERVIEWS = [Stage::Interviewing, Stage::Offer, Stage::Closed];

    /** @return array{0: Stage, 1: ?ClosedReason}|null */
    public static function for(ReplyCategory $category, Stage $current): ?array
    {
        return match ($category) {
            ReplyCategory::Rejection => $current === Stage::Closed ? null : [Stage::Closed, ClosedReason::Rejected],
            ReplyCategory::Interview, ReplyCategory::Assessment => in_array($current, self::PAST_INTERVIEWS, true)
                ? null : [Stage::Interviewing, null],
            ReplyCategory::Offer => $current === Stage::Offer ? null : [Stage::Offer, null],
            ReplyCategory::Acknowledgement, ReplyCategory::Question, ReplyCategory::Other => null,
        };
    }
}
