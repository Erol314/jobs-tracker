<?php

namespace App\Discovery\Boards;

use App\Discovery\Board;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Discovery\Http;
use Carbon\CarbonImmutable;
use Closure;

/** remoteok.com: the latest ~100 remote jobs of every kind. The first array item is their legal notice. */
class RemoteOk implements Board
{
    public function key(): string
    {
        return 'remoteok';
    }

    public function name(): string
    {
        return 'Remote OK';
    }

    public function homepage(): string
    {
        return 'https://remoteok.com';
    }

    public function fetch(array $keywords, ?Closure $progress = null): array
    {
        $progress?->__invoke('Downloading the latest Remote OK jobs', 0);
        $items = Http::client()->get('https://remoteok.com/api')->throw()->json() ?? [];
        $jobs = array_filter($items, fn ($j) => is_array($j) && isset($j['id'], $j['position']));

        return array_values(array_map(fn (array $j) => new FoundPosting(
            externalId: (string) $j['id'],
            url: $j['url'],
            title: $j['position'],
            company: $j['company'] ?? null,
            location: 'Remote'.(filled($j['location'] ?? null) ? " ({$j['location']})" : ''),
            description: Html::toMarkdown($j['description'] ?? ''),
            postedAt: isset($j['epoch']) ? CarbonImmutable::createFromTimestamp((int) $j['epoch']) : null,
            tags: $j['tags'] ?? [],
        ), $jobs));
    }
}
