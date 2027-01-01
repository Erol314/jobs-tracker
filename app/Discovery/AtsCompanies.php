<?php

declare(strict_types=1);

namespace App\Discovery;

use App\Models\AtsCompany;

/** The default company lists in resources/data/ats (from JobSync, MIT; see NOTICE.md). */
final class AtsCompanies
{
    /** Loads the default list the first time a provider is shown, so the Sources page has counts before any run. */
    public static function ensureLoaded(string $provider): void
    {
        if (config('services.ats.default_lists')
            && ! AtsCompany::where('provider', $provider)->where('origin', AtsCompany::DEFAULT)->exists()) {
            self::syncDefaults($provider);
        }
    }

    /**
     * How many companies a provider has, how many are read (enabled and not gone), how many the owner added and how
     * many LearnCompanies found.
     *
     * @return array{total: int, enabled: int, user: int, learned: int}
     */
    public static function counts(string $provider): array
    {
        $row = AtsCompany::where('provider', $provider)->selectRaw(
            'count(*) as total, sum(case when enabled and gone_at is null then 1 else 0 end) as enabled, '
            .'sum(case when origin = ? then 1 else 0 end) as user, '
            .'sum(case when origin = ? then 1 else 0 end) as learned', [AtsCompany::USER, AtsCompany::LEARNED]
        )->toBase()->first();

        $count = fn (mixed $n): int => is_numeric($n) ? (int) $n : 0; // SQLite sums come back as int or null

        return [
            'total' => $count($row->total ?? null),
            'enabled' => $count($row->enabled ?? null),
            'user' => $count($row->user ?? null),
            'learned' => $count($row->learned ?? null),
        ];
    }

    /**
     * Adds the companies of the default list that are not stored yet. A stored row is never changed, so a company
     * the owner switched off stays off.
     *
     * @return int how many were added
     */
    public static function syncDefaults(string $provider): int
    {
        $path = resource_path("data/ats/{$provider}.json");
        if (! is_file($path)) {
            return 0;
        }
        /** @var list<array{name: string, token: string}> $list */
        $list = json_decode((string) file_get_contents($path), true);
        $now = now();
        $rows = array_map(fn (array $c) => [
            'provider' => $provider, 'token' => $c['token'], 'name' => mb_substr($c['name'], 0, 200),
            'origin' => AtsCompany::DEFAULT, 'enabled' => true, 'misses' => 0,
            'created_at' => $now, 'updated_at' => $now,
        ], $list);

        $added = 0;
        foreach (array_chunk($rows, 500) as $chunk) {
            $added += AtsCompany::query()->insertOrIgnore($chunk);
        }

        return $added;
    }
}
