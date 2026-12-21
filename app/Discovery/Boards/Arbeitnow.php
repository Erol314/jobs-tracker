<?php

namespace App\Discovery\Boards;

use App\Discovery\Board;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Discovery\Http;
use Carbon\CarbonImmutable;
use Closure;

/** arbeitnow.com: the latest 300 jobs, mostly in Germany, remote and on-site. */
class Arbeitnow implements Board
{
    public function key(): string
    {
        return 'arbeitnow';
    }

    public function name(): string
    {
        return 'Arbeitnow';
    }

    public function homepage(): string
    {
        return 'https://www.arbeitnow.com';
    }

    public function fetch(array $keywords, ?Closure $progress = null): array
    {
        $progress?->__invoke('Downloading the latest Arbeitnow jobs', 0);
        $jobs = Http::client()->get('https://www.arbeitnow.com/api/job-board-api')->throw()->json('data') ?? [];

        return array_values(array_map(fn (array $j) => new FoundPosting(
            externalId: $j['slug'],
            url: $j['url'],
            title: $j['title'],
            company: $j['company_name'] ?? null,
            location: trim(($j['location'] ?? '').(($j['remote'] ?? false) ? ' (remote)' : '')) ?: null,
            description: Html::toText($j['description'] ?? ''),
            postedAt: isset($j['created_at']) ? CarbonImmutable::createFromTimestamp((int) $j['created_at']) : null,
            tags: array_values([...($j['tags'] ?? []), ...($j['job_types'] ?? [])]),
        ), $jobs));
    }
}
