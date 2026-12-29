<?php

declare(strict_types=1);

namespace App\Location;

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
 * - hybrid and on-site only in a work mode the owner wants, within the radius of one of their places, or in a
 *   country they would relocate to;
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
        if (! in_array($mode, $profile->work_modes ?? [], true)) {
            return [SkipReason::WorkMode, "{$label} work, which you do not want.", null];
        }

        $country = $verdict->workLocation->countryCode();
        if ($country !== null && in_array($country, $profile->relocation_countries ?? [], true)) {
            return [null, null, null];
        }

        $cityName = $verdict->workLocation->city;
        $city = $cityName !== null ? Cities::find($cityName, $country) : null;
        if ($city !== null && ($profile->places ?? []) !== []) {
            $nearest = collect($profile->places)
                ->map(fn (array $p) => [...$p, 'km' => (int) round(Cities::distanceKm($p['lat'], $p['lng'], $city['lat'], $city['lng']))])
                ->sortBy('km')->firstOrFail();
            if ($nearest['km'] <= $nearest['radius_km']) {
                return [null, null, $nearest['km']];
            }

            return [SkipReason::Distance, "{$label} in {$city['name']}, {$nearest['km']} km from {$nearest['name']} (your limit is {$nearest['radius_km']} km).", $nearest['km']];
        }

        $home = $profile->residence_country;
        $where = $country ?? $city['country'] ?? null;
        if (filled($where) && filled($home) && $where !== $home) {
            return [SkipReason::Distance, "{$label} in {$where}, where you do not live and would not relocate.", null];
        }

        return [null, null, null]; // somewhere in the home country, or not said: Claude's verdict stands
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
