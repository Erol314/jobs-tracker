<?php

declare(strict_types=1);

namespace App\Mail;

use App\Enums\ClosedReason;
use App\Enums\ReplyCategory;
use App\Enums\Stage;
use App\Enums\StageRule;
use App\Enums\Step;

/**
 * The stage and step a reply points to, if the job is not there yet, and the stage rule that covers it. Whether it
 * becomes a suggestion, a move or nothing is up to that rule's mode (App\Board\StageRules).
 */
final class ReplySuggestion
{
    /** Stages an interview or test-task reply cannot move a job on from. */
    private const PAST_INTERVIEWS = [Stage::Interviewing, Stage::Offer, Stage::Closed];

    /** @return array{0: Stage, 1: ?ClosedReason, 2: ?Step}|null */
    public static function for(ReplyCategory $category, Stage $current, ?Step $step = null): ?array
    {
        return match ($category) {
            ReplyCategory::Rejection => $current === Stage::Closed
                ? null : [Stage::Closed, ClosedReason::Rejected, null],
            ReplyCategory::Interview => in_array($current, self::PAST_INTERVIEWS, true)
                ? null : [Stage::Interviewing, null, Step::Screening],
            ReplyCategory::Assessment => in_array($current, self::PAST_INTERVIEWS, true)
                ? null : [Stage::Interviewing, null, Step::TestTask],
            ReplyCategory::Offer => $current === Stage::Offer ? null : [Stage::Offer, null, Step::Received],
            ReplyCategory::Acknowledgement => match (true) {
                in_array($current, [Stage::Inbox, Stage::ToApply], true) => [Stage::Applied, null, Step::Acknowledged],
                $current === Stage::Applied && $step === null => [Stage::Applied, null, Step::Acknowledged],
                default => null,
            },
            ReplyCategory::Question, ReplyCategory::Other => null,
        };
    }

    /** The rule whose mode decides what happens to the suggestion. */
    public static function rule(ReplyCategory $category, Stage $current): ?StageRule
    {
        return match ($category) {
            ReplyCategory::Rejection => StageRule::Rejection,
            ReplyCategory::Interview, ReplyCategory::Assessment => StageRule::Interview,
            ReplyCategory::Offer => StageRule::Offer,
            ReplyCategory::Acknowledgement => $current === Stage::Applied
                ? StageRule::Acknowledged : StageRule::ApplicationSent,
            ReplyCategory::Question, ReplyCategory::Other => null,
        };
    }
}
