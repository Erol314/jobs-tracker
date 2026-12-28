<?php

namespace App\Location;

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

    /**
     * @param  array<mixed>  $data  an assessment, with its computed fit
     * @return array{skip: string|null, reason: string|null, distance_km: int|null, timezone_mismatch: bool, priority: bool}
     */
    public static function evaluate(Profile $profile, array $data, ?JobPosting $job = null): array
    {
        [$skip, $reason, $distance] = self::place($profile, $data);
        $mismatch = self::timezoneMismatch($profile, $data);
        if ($skip === null && $mismatch && data_get($data, 'fit.score', 0) < self::TIMEZONE_MIN_FIT) {
            [$skip, $reason] = [SkipReason::Timezone, 'Working hours outside your timezone window, and the fit is below '.self::TIMEZONE_MIN_FIT.'.'];
        }

        return [
            'skip' => $skip?->value,
            'reason' => $reason,
            'distance_km' => $distance,
            'timezone_mismatch' => $mismatch,
            'priority' => self::priority($profile, $data, $job),
        ];
    }

    /**
     * @param  array<mixed>  $data
     * @return array{0: SkipReason|null, 1: string|null, 2: int|null}
     */
    private static function place(Profile $profile, array $data): array
    {
        $mode = data_get($data, 'remote_policy.type');
        if (! in_array($mode, ['hybrid', 'onsite'], true)) {
            return [null, null, null];
        }
        $label = $mode === 'onsite' ? 'On-site' : 'Hybrid';
        if (! in_array($mode, $profile->work_modes ?? [], true)) {
            return [SkipReason::WorkMode, "{$label} work, which you do not want.", null];
        }

        $country = data_get($data, 'work_location.country');
        $country = is_string($country) && $country !== '' ? strtoupper($country) : null;
        if ($country !== null && in_array($country, $profile->relocation_countries ?? [], true)) {
            return [null, null, null];
        }

        $cityName = data_get($data, 'work_location.city');
        $city = is_string($cityName) ? Cities::find($cityName, $country) : null;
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

    /** @param  array<mixed>  $data */
    private static function timezoneMismatch(Profile $profile, array $data): bool
    {
        $window = $profile->timezoneWindow();
        $from = data_get($data, 'timezone_requirement.utc_from');
        $to = data_get($data, 'timezone_requirement.utc_to');
        if ($window === null || ! is_numeric($from) || ! is_numeric($to)) {
            return false;
        }

        return max((float) $from, (float) $to) < $window[0] || min((float) $from, (float) $to) > $window[1];
    }

    /** @param  array<mixed>  $data */
    private static function priority(Profile $profile, array $data, ?JobPosting $job): bool
    {
        $wanted = $profile->priority_countries ?? [];
        if ($wanted === []) {
            return false;
        }
        // A short country list ties the job to those countries; "anywhere in the EU" names every one of them.
        $regions = (array) data_get($data, 'remote_policy.allowed_regions', []);
        $allowed = array_filter([...$regions, ...($job->allowed_countries ?? [])], 'is_string');
        $allowed = count($allowed) <= 3 ? array_map(Countries::code(...), $allowed) : [];
        $countries = [$data['company_country'] ?? null, data_get($data, 'work_location.country'), ...$allowed];
        $countries = array_map(fn ($c) => is_string($c) ? strtoupper($c) : null, $countries);

        return array_intersect($wanted, $countries) !== [];
    }
}
