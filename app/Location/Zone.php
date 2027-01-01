<?php

declare(strict_types=1);

namespace App\Location;

use App\Models\Profile;

/**
 * Where a job is, seen from the owner: the rows of the profile's "where × how" table (LocationRules). Hybrid and
 * on-site work is possible only where the owner can get to the office or would live, so the last two rows are remote
 * only.
 */
enum Zone: string
{
    case Near = 'near';
    case Country = 'country';
    case Relocate = 'relocate';
    case Region = 'region';
    case World = 'world';

    /** @return list<string> the work modes this row can be ticked for */
    public function modes(): array
    {
        return match ($this) {
            self::Region, self::World => ['remote'],
            self::Near, self::Country, self::Relocate => ['remote', 'hybrid', 'onsite'],
        };
    }

    /**
     * The zone of a hybrid or on-site place: a country the owner would move to, within the commute of one of their
     * places, the rest of their country, a target region, or anywhere else. Null when it can't be told (no country,
     * or in the home country with the city unknown or no place to measure from): the job is kept for Claude to judge.
     *
     * km, from and radius: the distance to the nearest place, its name and its commute radius, when measured.
     *
     * @return array{zone: self|null, km: int|null, from: string|null, radius: int|null}
     */
    public static function ofPlace(?string $city, ?string $country, Profile $profile): array
    {
        $country = filled($country) ? strtoupper($country) : null;
        $unknown = ['zone' => null, 'km' => null, 'from' => null, 'radius' => null];
        if ($country !== null && in_array($country, $profile->relocation_countries ?? [], true)) {
            return [...$unknown, 'zone' => self::Relocate];
        }
        $found = filled($city) ? Cities::find($city, $country) : null;
        $places = $profile->places ?? [];
        $measured = $unknown;
        if ($found !== null && $places !== []) {
            $nearest = collect($places)
                ->map(fn (array $p) => [...$p,
                    'km' => (int) round(Cities::distanceKm($p['lat'], $p['lng'], $found['lat'], $found['lng']))])
                ->sortBy('km')->firstOrFail();
            $measured = ['zone' => null, 'km' => $nearest['km'], 'from' => $nearest['name'],
                'radius' => $nearest['radius_km']];
            if ($nearest['km'] <= $nearest['radius_km']) {
                return [...$measured, 'zone' => self::Near];
            }
        }
        $where = $country ?? $found['country'] ?? null;
        $home = $profile->residence_country;
        if ($where === null || blank($home)) {
            return $unknown;
        }
        if ($where === $home) {
            return $measured['km'] === null ? $unknown : [...$measured, 'zone' => self::Country];
        }
        if (in_array($where, $profile->relocation_countries ?? [], true)) {
            return [...$measured, 'zone' => self::Relocate];
        }
        $zone = in_array($where, Regions::expand($profile->target_regions ?? []), true) ? self::Region : self::World;

        return [...$measured, 'zone' => $zone];
    }
}
