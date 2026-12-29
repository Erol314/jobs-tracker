<?php

declare(strict_types=1);

namespace App\Location;

/** Country groups the owner can target in one word, expanded to ISO 3166 codes. */
final class Regions
{
    public const EU = ['AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV',
        'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE'];

    public const GROUPS = [
        'EU' => self::EU,
        'EEA' => [...self::EU, 'IS', 'LI', 'NO'],
        'EUROPE' => [...self::EU, 'IS', 'LI', 'NO', 'CH', 'GB', 'AL', 'AD', 'BA', 'BY', 'FO', 'GG', 'GI', 'IM', 'JE',
            'MC', 'MD', 'ME', 'MK', 'RS', 'SM', 'UA', 'VA', 'XK'],
    ];

    public static function isGroup(string $entry): bool
    {
        return isset(self::GROUPS[strtoupper($entry)]);
    }

    /**
     * @param  list<string>  $entries  country codes and group names
     * @return list<string> country codes
     */
    public static function expand(array $entries): array
    {
        $codes = [];
        foreach ($entries as $entry) {
            $entry = strtoupper($entry);
            array_push($codes, ...(self::GROUPS[$entry] ?? [$entry]));
        }

        return array_values(array_unique($codes));
    }
}
