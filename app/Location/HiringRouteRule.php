<?php

declare(strict_types=1);

namespace App\Location;

use App\Assessment\Verdict\Verdict;
use App\Discovery\Countries;
use App\Enums\Eligibility;
use App\Enums\SkipReason;
use App\Models\CompanyHiringFact;
use App\Models\JobPosting;
use App\Models\Profile;

/**
 * A remote job limited to countries the owner neither lives in nor would move to (a target region or "anywhere
 * else" in the location table let it in) needs a way to hire them from home. Decided by the app from what Claude
 * read (contract_types), against the routes the owner ticked (hiring_routes):
 * - contractor or employer of record, offered and ticked: Claude's verdict stands;
 * - employee only: kept only when a company hiring fact says the company can hire in the owner's country;
 * - another stated route: skipped (HiringRoute);
 * - not said: kept as "ask them" (profile ask_when_route_unsaid) or skipped. An "ask them" job is "unclear" when
 *   Claude only inferred "likely", or said "not eligible" for the country limit alone (only_country_limit).
 * An "eligible" verdict quotes the posting, so it stands.
 */
final class HiringRouteRule
{
    /** Routes a job from another country can take, as contract_types and hiring_routes name them. */
    private const ROUTES = ['contractor' => 'contractor', 'eor' => 'eor'];

    public static function check(Profile $profile, Verdict $verdict, ?JobPosting $job): LocationResult
    {
        $none = new LocationResult;
        $allowed = array_values(array_unique([...$verdict->remotePolicy->allowedRegions,
            ...($job->allowed_countries ?? [])]));
        if ($verdict->remotePolicy->type !== 'remote_regions'
            || Countries::allows($allowed, $profile->workCountries()) !== false) {
            return $none; // open to where they live or would move, or it can't be told: Claude judges
        }
        $where = implode(', ', $allowed);
        $codes = array_filter(array_map(Countries::code(...), $allowed), fn (?string $c) => $c !== null);
        $zone = array_intersect($codes, Regions::expand($profile->target_regions ?? [])) !== []
            ? Zone::Region : Zone::World;
        if (! LocationRules::of($profile)->allows($zone, 'remote')) {
            $row = LocationRules::rowName($zone, $profile);

            return new LocationResult(skip: SkipReason::Location,
                reason: "Remote only in {$where}: you take no remote jobs {$row}.");
        }
        $claude = $verdict->eligibility();
        $types = $verdict->contractTypes;
        $routes = array_column($profile->hiring_routes ?? [], 'route');
        $open = array_intersect(array_keys(self::ROUTES), $types, $routes) !== [];
        if ($claude === Eligibility::Eligible || $open) {
            return $none;
        }
        $home = filled($profile->residence_country)
            ? (Countries::name($profile->residence_country) ?? $profile->residence_country) : 'your country';
        if (in_array('employment', $types, true) && self::canHireAtHome($profile, $job)) {
            return $none;
        }
        $stated = array_values(array_diff($types, ['unknown']));
        if ($stated !== []) {
            return new LocationResult(skip: SkipReason::HiringRoute, reason: "Remote only in {$where}, hiring "
                .self::named($stated).": not a way you can be hired from {$home}.");
        }
        if (! $profile->ask_when_route_unsaid) {
            return new LocationResult(skip: SkipReason::HiringRoute,
                reason: "Remote only in {$where}, and the posting doesn't say how it hires.");
        }
        $ask = "Remote only in {$where}, and the posting doesn't say how it hires: ask them whether they can hire "
            ."you from {$home}.";
        $unclear = $claude === Eligibility::Likely
            || ($claude === Eligibility::NotEligible && $verdict->eligibility->onlyCountryLimit);
        if ($claude === Eligibility::NotEligible && ! $unclear) {
            return $none; // something else rules the owner out: Claude's reason says what
        }

        return new LocationResult(reason: $ask, eligibility: Eligibility::Unclear, askThem: true);
    }

    /** Whether the company is known to hire in the owner's country (a hiring fact, Claude's or the owner's). */
    private static function canHireAtHome(Profile $profile, ?JobPosting $job): bool
    {
        if ($job?->company_id === null || blank($profile->residence_country)) {
            return false;
        }
        $fact = CompanyHiringFact::where('company_id', $job->company_id)
            ->where('country', $profile->residence_country)->latest('learned_at')->first();

        return $fact?->can_hire === true;
    }

    /** @param  list<string>  $types */
    private static function named(array $types): string
    {
        $names = ['employment' => 'employees', 'contractor' => 'contractors', 'eor' => 'through an employer of record'];

        return implode(' or ', array_map(fn (string $t) => $names[$t] ?? $t, $types));
    }
}
