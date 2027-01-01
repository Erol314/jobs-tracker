<?php

declare(strict_types=1);

namespace App\Location;

use App\Discovery\Countries;
use App\Models\Profile;

/**
 * The profile's "where × how" table: for each zone (Zone), the work modes the owner takes a job in there. A row
 * that isn't stored is read as DEFAULT, which is how the app worked before the table: remote anywhere the owner can
 * be hired from or has targeted, hybrid and on-site nowhere until ticked.
 */
final readonly class LocationRules
{
    public const MODES = ['remote', 'hybrid', 'onsite'];

    /** @var array<string, list<string>> */
    public const DEFAULT = ['near' => ['remote'], 'country' => ['remote'], 'relocate' => ['remote'],
        'region' => ['remote'], 'world' => []];

    /** @param  array<string, list<string>>  $rows  zone value => modes */
    public function __construct(private array $rows) {}

    public static function of(Profile $profile): self
    {
        $stored = $profile->location_rules ?? [];
        $rows = [];
        foreach (Zone::cases() as $zone) {
            $modes = $stored[$zone->value] ?? self::DEFAULT[$zone->value];
            $rows[$zone->value] = array_values(array_intersect($zone->modes(), $modes));
        }

        return new self($rows);
    }

    /**
     * The rows as stored: every zone, only the modes it can have (hybrid and on-site are dropped from the remote-only
     * rows), in the table's order.
     *
     * @param  array<array-key, mixed>  $rows  zone value => modes, as the form sends them
     * @return array<string, list<string>>
     */
    public static function normalize(array $rows): array
    {
        $clean = [];
        foreach (Zone::cases() as $zone) {
            $modes = $rows[$zone->value] ?? [];
            $sent = is_array($modes) ? array_filter($modes, is_string(...)) : [];
            $clean[$zone->value] = array_values(array_intersect($zone->modes(), $sent));
        }

        return $clean;
    }

    public function allows(Zone $zone, string $mode): bool
    {
        return in_array($mode, $this->rows[$zone->value] ?? [], true);
    }

    /** Whether any row has this mode ticked. */
    public function wants(string $mode): bool
    {
        foreach (Zone::cases() as $zone) {
            if ($this->allows($zone, $mode)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, list<string>> every row, as stored */
    public function rows(): array
    {
        return $this->rows;
    }

    /** What a row is called on the profile page, for this owner ("Within 30 km of Belgrade"). */
    public static function rowName(Zone $zone, Profile $profile): string
    {
        $home = $profile->homePlace();
        $country = filled($profile->residence_country)
            ? (Countries::name($profile->residence_country) ?? $profile->residence_country) : 'your country';

        return match ($zone) {
            Zone::Near => $home !== null ? "within {$home['radius_km']} km of {$home['name']}" : 'within your commute',
            Zone::Country => "elsewhere in {$country}",
            Zone::Relocate => 'in countries you would move to',
            Zone::Region => 'in your target regions',
            Zone::World => 'anywhere else',
        };
    }

    /** @return list<string> the table in plain words, one line per row ("Remote or hybrid jobs within 30 km of …") */
    public function describe(Profile $profile): array
    {
        $names = ['remote' => 'remote', 'hybrid' => 'hybrid', 'onsite' => 'on-site'];
        $lines = [];
        foreach (Zone::cases() as $zone) {
            $modes = $this->rows[$zone->value] ?? [];
            if ($zone === Zone::Relocate && ($profile->relocation_countries ?? []) === []) {
                $modes = array_values(array_intersect($modes, ['remote'])); // no country to have an office in
            }
            $modes = array_map(fn (string $m) => $names[$m] ?? $m, $modes);
            $where = self::rowName($zone, $profile);
            $lines[] = $modes === [] ? "No jobs {$where}." : ucfirst(self::join($modes))." jobs {$where}.";
        }

        return $lines;
    }

    /** @param  list<string>  $items */
    private static function join(array $items): string
    {
        $last = array_pop($items);

        return $items === [] ? (string) $last : implode(', ', $items).' or '.$last;
    }
}
