<?php

declare(strict_types=1);

namespace App\Usage;

use App\Assessment\AiUse;
use App\Enums\PauseReason;
use App\Models\AppSetting;
use App\Support\Text;

/**
 * The owner's daily and monthly spend limits. Spend is checked before every call to Claude and after every recorded
 * one, so a budget is passed by at most the calls already under way (a Claude Code run counts when it ends).
 */
final class AiBudget
{
    /** The budget that is spent, the monthly one first: lifting the daily one would not help. */
    public static function reached(): ?PauseReason
    {
        $s = AppSetting::current();
        if ($s->ai_budget_month !== null && AiSpend::month() >= $s->ai_budget_month) {
            return PauseReason::MonthBudget;
        }
        if ($s->ai_budget_day !== null && AiSpend::today() >= $s->ai_budget_day) {
            return PauseReason::DayBudget;
        }

        return null;
    }

    /** Pauses AI use when a budget is spent. */
    public static function enforce(): void
    {
        $reached = self::reached();
        if ($reached !== null) {
            AiUse::pause($reached);
        }
    }

    /**
     * Lifts a budget pause that no longer holds: a daily one on a new day, or either after the owner raised the
     * budget. A daily pause that runs into the monthly budget becomes a monthly one, which waits for the owner.
     *
     * @return int how many held tasks were started again
     */
    public static function liftEnded(bool $monthToo = false): int
    {
        $reason = AiUse::reason();
        if ($reason !== PauseReason::DayBudget && ! ($monthToo && $reason === PauseReason::MonthBudget)) {
            return 0;
        }
        $reached = self::reached();
        if ($reached === null) {
            return AiUse::resume();
        }
        if ($reached !== $reason) {
            AppSetting::current()->update(['ai_paused_reason' => $reached]);
        }

        return 0;
    }

    /** Why Resume can't work yet, or null when it can. */
    public static function blocksResume(): ?string
    {
        $s = AppSetting::current();

        return match (self::reached()) {
            PauseReason::MonthBudget => Text::t('This month\'s budget of :usd is spent. Raise it in Settings › AI '
                .'spend to resume.', ['usd' => self::usd($s->ai_budget_month)]),
            PauseReason::DayBudget => Text::t('Today\'s budget of :usd is spent. AI use resumes by itself tomorrow, '
                .'or raise the budget in Settings › AI spend.', ['usd' => self::usd($s->ai_budget_day)]),
            default => null,
        };
    }

    private static function usd(?float $amount): string
    {
        return '$'.number_format($amount ?? 0, 2);
    }
}
