<?php

declare(strict_types=1);

namespace App\Discovery;

use App\Location\Cities;
use App\Models\Profile;

/**
 * Drops, before anything is stored, a hybrid or on-site posting whose place clearly does not fit the owner, by the
 * same rules LocationCheck applies after Claude's check: a work mode they want, and a country they would move to,
 * a city within the radius of one of their places, or (city unknown) their home country. Postings that do not say
 * how they are worked (workplace null) and remote ones are always kept: remote limits are handled by
 * allowedCountries, and Claude judges the rest.
 */
final class PlaceFilter
{
    public static function keeps(FoundPosting $p, Profile $profile): bool
    {
        if ($p->workplace === null || $p->workplace === 'remote') {
            return true;
        }
        if (! in_array($p->workplace, $profile->work_modes ?? [], true)) {
            return false;
        }
        if ($p->places === []) {
            return true;
        }
        foreach ($p->places as $place) {
            if (self::fits($place, $profile)) {
                return true;
            }
        }

        return false;
    }

    /** @param  array{city: string|null, country: string|null}  $place */
    private static function fits(array $place, Profile $profile): bool
    {
        $country = $place['country'];
        if ($country !== null && in_array($country, $profile->relocation_countries ?? [], true)) {
            return true;
        }
        $city = $place['city'] === null ? null : Cities::find($place['city'], $country);
        if ($city !== null && ($profile->places ?? []) !== []) {
            foreach ($profile->places as $home) {
                $km = Cities::distanceKm($home['lat'], $home['lng'], $city['lat'], $city['lng']);
                if ($km <= $home['radius_km']) {
                    return true;
                }
            }

            return false;
        }
        $where = $country ?? $city['country'] ?? null;

        return $where === null || $profile->residence_country === null || $where === $profile->residence_country;
    }
}
