<?php

namespace App\Enums;

/**
 * Rules that move a job between stages on their own, each with a mode (Off / Suggest / Auto) and editable numbers.
 * Each trigger matches at most one rule per job. See App\Board\StageRules.
 */
enum StageRule: string
{
    /** A check says eligible, with a good fit and working hours in the owner's window: Inbox → To apply. */
    case EligibleFit = 'eligible_fit';
    /** A check says likely eligible, with a high fit: Inbox → To apply. */
    case LikelyFit = 'likely_fit';

    public function defaultMode(): RuleMode
    {
        return match ($this) {
            self::EligibleFit => RuleMode::Auto,
            default => RuleMode::Suggest,
        };
    }

    /** @return array{fit?: int, days?: int} the numbers the owner can change */
    public function defaultNumbers(): array
    {
        return match ($this) {
            self::EligibleFit => ['fit' => 70],
            self::LikelyFit => ['fit' => 80],
        };
    }

    /** @return list<RuleMode> */
    public function modes(): array
    {
        return [RuleMode::Off, RuleMode::Suggest, RuleMode::Auto];
    }

    /** What happens, for the settings page and the timeline, e.g. "eligible, fit ≥ 70". */
    public function label(int $fit = 0, int $days = 0): string
    {
        return match ($this) {
            self::EligibleFit => "eligible, fit ≥ {$fit}, hours fit",
            self::LikelyFit => "likely, fit ≥ {$fit}",
        };
    }
}
