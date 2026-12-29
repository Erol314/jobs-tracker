<?php

declare(strict_types=1);

namespace App\Discovery\Boards;

use App\Discovery\Board;
use App\Discovery\BoardJson;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Discovery\Http;
use App\Discovery\Json\RemoteOkJob;
use Carbon\CarbonImmutable;
use Closure;

/** remoteok.com: the latest ~100 remote jobs of every kind. The first array item is their legal notice. */
class RemoteOk implements Board
{
    #[\Override]
    public function key(): string
    {
        return 'remoteok';
    }

    #[\Override]
    public function name(): string
    {
        return 'Remote OK';
    }

    #[\Override]
    public function homepage(): string
    {
        return 'https://remoteok.com';
    }

    #[\Override]
    public function fetch(array $keywords, ?Closure $progress = null): array
    {
        $progress?->__invoke('Downloading the latest Remote OK jobs', 0);
        $items = Http::client()->get('https://remoteok.com/api')->throw()->json();
        // The legal notice is the one item without a position.
        $jobs = is_array($items)
            ? array_values(array_filter($items, fn ($j) => is_array($j) && isset($j['position'])))
            : null;

        return array_map(fn (RemoteOkJob $j) => new FoundPosting(
            externalId: (string) $j->id,
            url: $j->url,
            title: $j->position,
            company: $j->company,
            location: 'Remote'.(filled($j->location) ? " ({$j->location})" : ''),
            description: Html::toMarkdown($j->description ?? ''),
            postedAt: $j->epoch !== null ? CarbonImmutable::createFromTimestamp($j->epoch) : null,
            tags: $j->tags,
        ), BoardJson::items($this->name(), RemoteOkJob::class, $jobs));
    }
}
