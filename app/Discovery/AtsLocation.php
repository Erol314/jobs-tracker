<?php

declare(strict_types=1);

namespace App\Discovery;

use Illuminate\Support\Str;

/**
 * Reads the free-text location of a company board posting ("Remote - US", "San Francisco, CA", "Remote (Europe)",
 * "Belgrade, Serbia; Remote, Germany") into whether it is remote, hybrid or on-site, its places and its regions.
 * Only what can be read for sure is kept: a place with no known country is left for Claude to judge.
 *
 * @phpstan-type Place array{city: string|null, country: string|null}
 * @phpstan-type Parsed array{workplace: 'remote'|'hybrid'|'onsite', places: list<Place>, regions: list<string>}
 */
final class AtsLocation
{
    private const REMOTE = '/\b(remote|anywhere|distributed|work from home)\b/i';

    private const HYBRID = '/\bhybrid\b/i';

    /** Words that say how, not where: removed before the place is read. */
    private const MODE_WORDS = '/\b(remote|anywhere|distributed|work from home|hybrid|on-?site|in[- ]office|fully)\b/i';

    /** Words that qualify a place ("US only", "US-based", "EMEA time zones"): removed before the place is read. */
    private const QUALIFIERS = '/\b(only|based|preferred|eligible|time ?zones?)\b/i';

    private const WORLD = ['worldwide', 'world wide', 'global', 'international', 'anywhere', 'any location'];

    /** Lower-cased region words, as written back. */
    private const REGIONS = ['europe' => 'Europe', 'emea' => 'EMEA', 'eu' => 'EU', 'european union' => 'EU',
        'eea' => 'EEA',
        'americas' => 'Americas', 'north america' => 'North America', 'latam' => 'LATAM',
        'latin america' => 'Latin America', 'apac' => 'APAC', 'asia' => 'Asia', 'asia pacific' => 'Asia Pacific'];

    /** Two-letter codes boards write after a city: US states, DC, and Canadian provinces. */
    private const STATE_CODES = ['AL', 'AK', 'AZ', 'AR', 'CA', 'CO', 'CT', 'DE', 'FL', 'GA', 'HI', 'ID', 'IL', 'IN',
        'IA', 'KS', 'KY', 'LA', 'ME', 'MD', 'MA', 'MI', 'MN', 'MS', 'MO', 'MT', 'NE', 'NV', 'NH', 'NJ', 'NM', 'NY',
        'NC', 'ND', 'OH', 'OK', 'OR', 'PA', 'RI', 'SC', 'SD', 'TN', 'TX', 'UT', 'VT', 'VA', 'WA', 'WV', 'WI', 'WY',
        'DC'];

    private const PROVINCE_CODES = ['AB', 'BC', 'MB', 'NB', 'NL', 'NS', 'NT', 'NU', 'ON', 'PE', 'QC', 'SK', 'YT'];

    private const STATE_NAMES = ['alabama', 'alaska', 'arizona', 'arkansas', 'california', 'colorado', 'connecticut',
        'delaware', 'florida', 'hawaii', 'idaho', 'illinois', 'indiana', 'iowa', 'kansas', 'kentucky', 'louisiana',
        'maine', 'maryland', 'massachusetts', 'michigan', 'minnesota', 'mississippi', 'missouri', 'montana', 'nebraska',
        'nevada', 'new hampshire', 'new jersey', 'new mexico', 'north carolina', 'north dakota', 'ohio', 'oklahoma',
        'oregon', 'pennsylvania', 'rhode island', 'south carolina', 'south dakota', 'tennessee', 'texas', 'utah',
        'vermont', 'virginia', 'west virginia', 'wisconsin', 'wyoming'];

    /** Short forms Countries does not list. */
    private const COUNTRY_ALIASES = ['us' => 'US', 'u.s.' => 'US', 'u.s.a.' => 'US', 'uk' => 'GB', 'u.k.' => 'GB',
        'uae' => 'AE'];

    /**
     * @return Parsed
     */
    public static function parse(string ...$locations): array
    {
        $parts = [];
        foreach ($locations as $location) {
            array_push($parts, ...Str::of($location)->split('/\s*(?:;|\||\bor\b|\s\/\s)\s*/i')->all());
        }
        $parts = array_values(array_filter(array_map('trim', $parts), fn (string $p) => $p !== ''));

        $all = implode(' ', $parts);
        $workplace = match (true) {
            preg_match(self::REMOTE, $all) === 1 => 'remote',
            preg_match(self::HYBRID, $all) === 1 => 'hybrid',
            default => 'onsite',
        };

        $places = [];
        $regions = [];
        foreach ($parts as $part) {
            [$place, $partRegions] = self::place($part);
            array_push($regions, ...$partRegions);
            if ($place !== null && ! in_array($place, $places, true)) {
                $places[] = $place;
            }
        }

        return ['workplace' => $workplace, 'places' => $places, 'regions' => array_values(array_unique($regions))];
    }

    /**
     * For a remote posting: the countries (by name) and regions it is limited to; null when it names none.
     *
     * @param  Parsed  $parsed
     * @return list<string>|null
     */
    public static function allowedCountries(array $parsed): ?array
    {
        if ($parsed['workplace'] !== 'remote') {
            return null;
        }
        $names = array_filter(array_map(
            fn (array $p) => $p['country'] === null ? null : Countries::name($p['country']),
            $parsed['places'],
        ), filled(...));
        $allowed = array_values(array_unique([...$names, ...$parsed['regions']]));

        return $allowed === [] ? null : $allowed;
    }

    /**
     * One part of a location: its place (or null when it names none) and the regions it names.
     *
     * @return array{0: Place|null, 1: list<string>}
     */
    private static function place(string $part): array
    {
        $text = preg_replace([self::MODE_WORDS, self::QUALIFIERS], ' ', $part) ?? $part;
        $text = preg_replace('/[()\[\]]|\s[-–—]\s|^\s*[-–—]|[-–—]\s*$/u', ',', $text) ?? $text;
        $tokens = array_values(array_filter(
            array_map(fn (string $t) => trim($t, " \t/.-"), explode(',', $text)),
            fn (string $t) => preg_match('/\pL/u', $t) === 1,
        ));

        $city = null;
        $country = null;
        $regions = [];
        foreach ($tokens as $token) {
            $lower = mb_strtolower($token);
            if (in_array($lower, self::WORLD, true)) {
                continue;
            }
            if (isset(self::REGIONS[$lower])) {
                $regions[] = self::REGIONS[$lower];

                continue;
            }
            $code = self::country($token);
            if ($code !== null) {
                $country = $code;
            } elseif ($city === null) {
                $city = $token;
            }
        }

        return [$city === null && $country === null ? null : ['city' => $city, 'country' => $country], $regions];
    }

    /** The ISO code a token stands for: a country, a US state, or a Canadian province. */
    private static function country(string $token): ?string
    {
        $first = strtok($token, ' ');
        $bare = strtoupper(str_replace('.', '', $first === false ? $token : $first));
        if (strlen($bare) === 2 && $token === strtoupper($token) || $bare === 'DC') {
            if (in_array($bare, self::STATE_CODES, true)) {
                return 'US';
            }
            if (in_array($bare, self::PROVINCE_CODES, true)) {
                return 'CA';
            }
        }
        $lower = mb_strtolower($token);

        return self::COUNTRY_ALIASES[$lower]
            ?? Countries::code($token)
            ?? (in_array($lower, self::STATE_NAMES, true) ? 'US' : null);
    }
}
