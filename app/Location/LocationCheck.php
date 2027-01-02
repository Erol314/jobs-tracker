<?php

declare(strict_types=1);

namespace App\Location;

use App\Assessment\EmploymentTypeRule;
use App\Assessment\LanguageRule;
use App\Assessment\SalaryRule;
use App\Assessment\SeniorityRule;
use App\Assessment\Verdict\TimezoneRequirement;
use App\Assessment\Verdict\Verdict;
use App\Discovery\Countries;
use App\Enums\SkipReason;
use App\Models\JobPosting;
use App\Models\Profile;

/**
 * Where and when a checked job is worked, against where and when the owner can work. Decided by the app from what
 * Claude read in the posting, so the same rule holds for every job and changes as soon as the profile does:
 * - remote work happens at home: always fine here (Claude judges whether the company can hire from there);
 * - hybrid and on-site only where the profile's location table ticks that mode for the job's zone (LocationRules:
 *   within the commute, elsewhere in the home country, in a country they would move to);
 * - remote jobs limited to other countries need a way to hire the owner from home (HiringRouteRule);
 * - the job's level (SeniorityRule), the languages it requires (LanguageRule), its pay (SalaryRule) and its
 *   employment type (EmploymentTypeRule) against the owner's: not place or time, but decided the same way, so they
 *   share this result, its skip and its re-apply on profile changes;
 * - working hours outside the owner's timezone window rank the job last, and skip it unless the fit is strong;
 * - a job tied to a priority country ranks higher.
 */
final class LocationCheck
{
    /** A job outside the timezone window is kept only from this fit score up. */
    public const TIMEZONE_MIN_FIT = 70;

    /** @param  int  $fitScore  the job's computed fit (FitScore) */
    public static function evaluate(
        Profile $profile,
        Verdict $verdict,
        int $fitScore,
        ?JobPosting $job = null,
    ): LocationResult {
        [$skip, $reason, $distance] = self::place($profile, $verdict);
        $route = HiringRouteRule::check($profile, $verdict, $job);
        [$skip, $reason] = $skip !== null ? [$skip, $reason] : [$route->skip, $route->reason];
        // The job's other facts, in order: the first skip gives the reason, notes only count for a kept job.
        $notes = [];
        $rules = [SeniorityRule::check($profile, $verdict), LanguageRule::check($profile, $verdict),
            SalaryRule::check($profile, $verdict), EmploymentTypeRule::check($profile, $verdict)];
        foreach ($rules as [$ruleSkip, $ruleReason, $ruleNotes]) {
            [$skip, $reason] = $skip === null && $ruleSkip !== null ? [$ruleSkip, $ruleReason] : [$skip, $reason];
            $notes = [...$notes, ...$ruleNotes];
        }
        $mismatch = self::timezoneMismatch($profile, $verdict->timezoneRequirement);
        if ($skip === null && $mismatch && $fitScore < self::TIMEZONE_MIN_FIT) {
            [$skip, $reason] = [SkipReason::Timezone, 'Working hours outside your timezone window, and the fit is below '.self::TIMEZONE_MIN_FIT.'.'];
        }

        return new LocationResult(
            skip: $skip,
            reason: $reason,
            distanceKm: $distance,
            timezoneMismatch: $mismatch,
            priority: self::priority($profile, $verdict, $job),
            eligibility: $skip === null ? $route->eligibility : null,
            askThem: $skip === null && $route->askThem,
            notes: $skip === null ? $notes : [],
        );
    }

    /** @return array{0: SkipReason|null, 1: string|null, 2: int|null} */
    private static function place(Profile $profile, Verdict $verdict): array
    {
        $mode = $verdict->remotePolicy->type;
        if (! in_array($mode, ['hybrid', 'onsite'], true)) {
            return [null, null, null];
        }
        $label = $mode === 'onsite' ? 'On-site' : 'Hybrid';
        $rules = LocationRules::of($profile);
        if (! $rules->wants($mode)) {
            return [SkipReason::WorkMode, "{$label} work, which you do not want anywhere.", null];
        }
        $where = $verdict->workLocation;
        ['zone' => $zone, 'km' => $km, 'from' => $from, 'radius' => $radius]
            = Zone::ofPlace($where->city, $where->countryCode(), $profile);
        if ($zone === null || $rules->allows($zone, $mode)) {
            return [null, null, $zone === Zone::Near ? $km : null]; // not told: Claude's verdict stands
        }
        $code = $where->countryCode();
        $country = $code !== null ? Countries::name($code) ?? $code : null;
        $place = implode(', ', array_filter([$where->city, $country], filled(...)));
        $distance = $km !== null && $from !== null && $radius !== null
            ? ", {$km} km from {$from} (your commute is {$radius} km)" : '';
        $row = LocationRules::rowName($zone, $profile);

        return [SkipReason::Distance, "{$label} in {$place}{$distance}: you take no ".strtolower($label)
            ." jobs {$row}.", $km];
    }

    private static function timezoneMismatch(Profile $profile, TimezoneRequirement $hours): bool
    {
        $window = $profile->timezoneWindow();
        [$from, $to] = [$hours->utcFrom, $hours->utcTo];
        if ($window === null || $from === null || $to === null) {
            return false;
        }

        return max($from, $to) < $window[0] || min($from, $to) > $window[1];
    }

    private static function priority(Profile $profile, Verdict $verdict, ?JobPosting $job): bool
    {
        $wanted = $profile->priority_countries ?? [];
        if ($wanted === []) {
            return false;
        }
        // A short country list ties the job to those countries; "anywhere in the EU" names every one of them.
        $allowed = [...$verdict->remotePolicy->allowedRegions, ...($job->allowed_countries ?? [])];
        $allowed = count($allowed) <= 3 ? array_map(Countries::code(...), $allowed) : [];
        $countries = [$verdict->companyCountry, $verdict->workLocation->country, ...$allowed];
        $countries = array_map(fn (?string $c) => $c !== null ? strtoupper($c) : null, $countries);

        return array_intersect($wanted, $countries) !== [];
    }
}
