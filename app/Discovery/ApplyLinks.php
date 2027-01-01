<?php

declare(strict_types=1);

namespace App\Discovery;

use App\Discovery\Boards\CompanyBoard;
use App\Models\JobPosting;

/**
 * Every address a job was found at, best place to apply first: the company's own job board (CompanyBoard), then
 * boards that let anyone reach Apply, then boards that gate Apply by work permit (GatesApply). Within a rank the
 * stored order stays: the board that found the job first, then the others as they saw it. A job added by hand keeps
 * its own address first.
 */
final class ApplyLinks
{
    /**
     * Each link's source is the board's name; location is where the company's own posting places the job, when
     * OwnPostings found it.
     *
     * @param  array<string, Board>  $boards  by key (Boards::all())
     * @return list<array{key: string, source: string, url: string, location: string|null}>
     */
    public static function for(JobPosting $job, array $boards): array
    {
        $first = filled($job->url) ? [['source' => $job->source, 'url' => $job->url]] : [];
        $found = [...$first, ...($job->also_seen ?? [])];
        $links = [];
        foreach ($found as $seen) {
            $board = $boards[$seen['source']] ?? null;
            $rank = match (true) {
                $board instanceof CompanyBoard => 0,
                $board instanceof GatesApply => 2,
                default => 1,
            };
            $name = $board?->name() ?? 'added by hand';
            $link = ['key' => $seen['source'], 'source' => $name, 'url' => $seen['url'],
                'location' => $seen['location'] ?? null];
            $links[] = ['rank' => $rank, 'link' => $link];
        }
        usort($links, fn (array $a, array $b) => $a['rank'] <=> $b['rank']); // stable: ties keep the stored order

        return array_column($links, 'link');
    }
}
