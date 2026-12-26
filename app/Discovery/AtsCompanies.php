<?php

namespace App\Discovery;

use App\Models\AtsCompany;

/** The default company lists in resources/data/ats (from JobSync, MIT; see NOTICE.md). */
final class AtsCompanies
{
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
            'origin' => AtsCompany::DEFAULT, 'enabled' => true, 'misses' => 0, 'created_at' => $now, 'updated_at' => $now,
        ], $list);

        $added = 0;
        foreach (array_chunk($rows, 500) as $chunk) {
            $added += AtsCompany::query()->insertOrIgnore($chunk);
        }

        return $added;
    }
}
