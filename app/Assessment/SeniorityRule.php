<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Assessment\Verdict\Verdict;
use App\Enums\SkipReason;
use App\Models\Profile;

/**
 * A job's level (as Claude read it) against the owner's, on one ladder (Seniority). Decided by the app, so the
 * owner's reach (profile seniority_reach_up and seniority_reach_down) re-sorts saved jobs at once:
 * - more steps above or below the owner's level than their reach: skipped (Seniority);
 * - above, within reach: kept, noted "stretch role";
 * - a people-manager role: skipped unless the owner takes manager roles.
 * A level the posting doesn't say, or a profile without one, decides nothing.
 */
final class SeniorityRule
{
    /** @return array{0: SkipReason|null, 1: string|null, 2: string|null} skip, its reason, a note for the card */
    public static function check(Profile $profile, Verdict $verdict): array
    {
        if ($verdict->managesPeople && ! $profile->takes_manager_roles) {
            return [SkipReason::Seniority, 'A people-manager role: you take no manager roles.', null];
        }
        $own = Seniority::fromText($profile->seniority);
        $job = Seniority::fromText($verdict->seniority);
        if ($own === null || $job === null) {
            return [null, null, null];
        }
        $gap = $job->step() - $own->step();
        $steps = fn (int $n) => $n === 1 ? '1 step' : "{$n} steps";
        if ($gap > $profile->seniority_reach_up) {
            return [SkipReason::Seniority, ucfirst($job->label())." role, {$steps($gap)} above your {$own->label()} "
                ."level: you reach {$steps($profile->seniority_reach_up)} up.", null];
        }
        if (-$gap > $profile->seniority_reach_down) {
            return [SkipReason::Seniority, ucfirst($job->label())." role, {$steps(-$gap)} below your {$own->label()} "
                ."level: you take {$steps($profile->seniority_reach_down)} down.", null];
        }

        return [null, null, $gap > 0 ? 'stretch role' : null];
    }
}
