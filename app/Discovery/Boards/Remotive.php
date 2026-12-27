<?php

namespace App\Discovery\Boards;

use App\Discovery\Board;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Discovery\Http;
use Carbon\CarbonImmutable;
use Closure;

/** remotive.com: a small remote-jobs feed, 24 h delayed. Its terms ask for at most 4 requests a day. */
class Remotive implements Board
{
    public function key(): string
    {
        return 'remotive';
    }

    public function name(): string
    {
        return 'Remotive';
    }

    public function homepage(): string
    {
        return 'https://remotive.com';
    }

    public function fetch(array $keywords, ?Closure $progress = null): array
    {
        $progress?->__invoke('Downloading the Remotive feed', 0);
        $jobs = Http::client()->get('https://remotive.com/api/remote-jobs')->throw()->json('jobs') ?? [];

        return array_values(array_map(fn (array $j) => new FoundPosting(
            externalId: (string) $j['id'],
            url: $j['url'],
            title: $j['title'],
            company: $j['company_name'] ?? null,
            location: 'Remote'.(filled($j['candidate_required_location'] ?? null) ? " ({$j['candidate_required_location']})" : ''),
            description: Html::toMarkdown($j['description'] ?? ''),
            postedAt: isset($j['publication_date']) ? CarbonImmutable::parse($j['publication_date']) : null,
            tags: $j['tags'] ?? [],
        ), $jobs));
    }
}
