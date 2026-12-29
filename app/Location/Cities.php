<?php

declare(strict_types=1);

namespace App\Location;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * Every city over 15,000 people with its coordinates (resources/data/cities.tsv, built by build-cities.py from
 * GeoNames, CC BY 4.0), to measure how far a hybrid or on-site job is from where the owner lives.
 */
final class Cities
{
    /**
     * The most populous city of that name, in that country when given. Primary names win over alternate ones, so
     * "Paris" is the French capital even though another city is also called that somewhere.
     *
     * @return array{name: string, country: string, lat: float, lng: float}|null
     */
    public static function find(string $name, ?string $country = null): ?array
    {
        $needle = self::normalize($name);
        if ($needle === '') {
            return null;
        }
        $country = filled($country) ? strtoupper($country) : null;

        $alternate = null;
        $file = fopen(resource_path('data/cities.tsv'), 'r');
        if ($file === false) {
            throw new RuntimeException('Cannot read resources/data/cities.tsv.');
        }
        while (($line = fgets($file)) !== false) {
            if (! str_contains($line, $needle) || ($country !== null && ! str_starts_with($line, $country."\t"))) {
                continue;
            }
            $fields = explode("\t", rtrim($line, "\n"));
            if (count($fields) !== 5) {
                continue; // not a city line
            }
            [$cc, $lat, $lng, $display, $names] = $fields;
            $names = explode('|', $names);
            $city = ['name' => $display, 'country' => $cc, 'lat' => (float) $lat, 'lng' => (float) $lng];
            if ($names[0] === $needle) {
                fclose($file);

                return $city;
            }
            if ($alternate === null && in_array($needle, $names, true)) {
                $alternate = $city;
            }
        }
        fclose($file);

        return $alternate;
    }

    /** Great-circle distance in km. */
    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** ASCII, lower case, words separated by one space: "Niš" and "nis" are the same. */
    public static function normalize(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($name))));
    }
}
