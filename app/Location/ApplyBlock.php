<?php

declare(strict_types=1);

namespace App\Location;

use App\Discovery\ApplyLinks;
use App\Discovery\Board;
use App\Discovery\Countries;
use App\Discovery\GatesApply;
use App\Models\JobPosting;
use App\Models\Profile;

/**
 * Whether the board a job came from will refuse the owner at its Apply button: the board gates applying by work
 * permit (GatesApply), it limits the job to countries, and none of them is one the owner can work in (where they
 * live, a citizenship, or the EU with EU work authorization). Its labels can be narrower than the posting, so the
 * job page then offers the same job on other boards (best first, as ApplyLinks ranks them) and a web search for the
 * company's own posting.
 */
final class ApplyBlock
{
    /**
     * @param  array<string, Board>  $boards  by key (Boards::all())
     * @return array{board: string, countries: list<string>,
     *     elsewhere: list<array{source: string, url: string, location: string|null}>, search_url: string}|null
     */
    public static function for(JobPosting $job, Profile $profile, array $boards): ?array
    {
        $board = $boards[$job->source] ?? null;
        $countries = $job->allowed_countries ?? [];
        $permits = self::permits($profile);
        if (! $board instanceof GatesApply || $countries === [] || $permits === []) {
            return null;
        }
        if (Countries::allows($countries, $permits) !== false) {
            return null;
        }
        $elsewhere = [];
        foreach (ApplyLinks::for($job, $boards) as $link) {
            if (! ($boards[$link['key']] ?? null) instanceof GatesApply) {
                $elsewhere[] = ['source' => $link['source'], 'url' => $link['url'], 'location' => $link['location']];
            }
        }
        $query = trim(($job->company->name ?? '').' "'.($job->title ?? '').'" careers');

        return [
            'board' => $board->name(),
            'countries' => $countries,
            'elsewhere' => $elsewhere,
            'search_url' => 'https://duckduckgo.com/?q='.rawurlencode($query),
        ];
    }

    /** @return list<string> ISO codes of the countries the owner may work in */
    private static function permits(Profile $profile): array
    {
        $codes = [$profile->residence_country, ...($profile->citizenships ?? [])];
        if ($profile->has_eu_work_authorization) {
            $codes = [...$codes, ...Regions::EU];
        }

        return array_values(array_unique(array_filter($codes, filled(...))));
    }
}
