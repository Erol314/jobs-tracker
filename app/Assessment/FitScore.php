<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Assessment\Verdict\Verdict;

/**
 * The fit score, computed from the posting's requirements as Claude matched them against the CV, so it is the
 * same rule for every job and can be explained line by line. Claude's own estimate is used only when a posting
 * lists no requirements.
 */
final class FitScore
{
    public const IMPORTANCE = ['must' => 3, 'important' => 2, 'nice' => 1];

    public const MATCH = ['strong' => 1.0, 'partial' => 0.5, 'none' => 0.0];

    public const CATEGORIES = ['skill', 'experience', 'domain', 'language', 'education', 'other'];

    /** Highest score possible with 1, 2, 3+ must-haves the CV does not show. */
    private const MISSING_MUST_CAPS = [1 => 60, 2 => 45, 3 => 30];

    /** Points per business domain the job shares with the CV (SaaS, invoicing...), and their maximum. */
    private const DOMAIN_POINTS = 4;

    private const DOMAIN_MAX = 10;

    private const RED_FLAG_POINTS = 5;

    private const RED_FLAG_MAX = 15;

    public static function compute(Verdict $verdict): Fit
    {
        $redFlags = min(self::RED_FLAG_MAX, count($verdict->redFlags) * self::RED_FLAG_POINTS);

        if ($verdict->requirements === []) {
            return new Fit(score: self::clamp($verdict->fitScore ?? 0), source: 'claude');
        }

        $weights = $earned = 0.0;
        $missingMust = 0;
        foreach ($verdict->requirements as $r) {
            $w = self::IMPORTANCE[$r->importance];
            $weights += $w;
            $earned += $w * self::MATCH[$r->match];
            if ($r->importance === 'must' && $r->match === 'none') {
                $missingMust++;
            }
        }
        $base = (int) round(100 * $earned / $weights);
        $domains = min(self::DOMAIN_MAX, count($verdict->domainOverlap) * self::DOMAIN_POINTS);
        $cap = $missingMust > 0 ? self::MISSING_MUST_CAPS[min(3, $missingMust)] : null;

        $score = $base + $domains - $redFlags;
        if ($cap !== null) {
            $score = min($score, $cap);
        }

        return new Fit(score: self::clamp($score), source: 'requirements', base: $base, domainBonus: $domains,
            redFlagPenalty: $redFlags, missingMust: $missingMust, cap: $cap);
    }

    private static function clamp(int $score): int
    {
        return max(0, min(100, $score));
    }
}
