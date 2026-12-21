<?php

namespace App\Discovery;

/**
 * Country names as job boards write them, mapped to ISO 3166 codes (resources/data/countries.json, built from the
 * system's iso-codes data plus common spellings such as "Russia" and "Turkey").
 */
final class Countries
{
    /** @var array<string, string>|null lower-cased name => code */
    private static ?array $codes = null;

    public static function code(string $name): ?string
    {
        if (self::$codes === null) {
            self::$codes = [];
            $data = json_decode((string) file_get_contents(resource_path('data/countries.json')), true);
            foreach ($data as $code => $names) {
                foreach ($names as $n) {
                    self::$codes[mb_strtolower($n)] = $code;
                }
            }
        }

        return self::$codes[mb_strtolower(trim($name))] ?? null;
    }

    /**
     * May someone who can live in one of $codes take a job limited to $allowed?
     * true: one of them is allowed; false: every entry is a country and none is theirs;
     * null: no limit, or an entry is not a country ("Europe", "EMEA"), so it is left for Claude to judge.
     *
     * @param  list<string>  $allowed  country names from the posting
     * @param  list<string>  $codes  ISO codes the owner can work from
     */
    public static function allows(array $allowed, array $codes): ?bool
    {
        if ($allowed === [] || $codes === []) {
            return null;
        }
        $allowedCodes = array_map(self::code(...), $allowed);
        if (array_intersect($allowedCodes, $codes) !== []) {
            return true;
        }

        return in_array(null, $allowedCodes, true) ? null : false;
    }
}
