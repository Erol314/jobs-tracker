<?php

declare(strict_types=1);

namespace App\Discovery\Boards;

use App\Discovery\Board;
use App\Discovery\BoardJson;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Discovery\Http;
use App\Discovery\Json\RemotiveJob;
use Carbon\CarbonImmutable;
use Closure;

/** remotive.com: a small remote-jobs feed, 24 h delayed. Its terms ask for at most 4 requests a day. */
class Remotive implements Board
{
    #[\Override]
    public function key(): string
    {
        return 'remotive';
    }

    #[\Override]
    public function name(): string
    {
        return 'Remotive';
    }

    #[\Override]
    public function homepage(): string
    {
        return 'https://remotive.com';
    }

    #[\Override]
    public function fetch(array $keywords, ?Closure $progress = null): array
    {
        $progress?->__invoke('Downloading the Remotive feed', 0);
        $jobs = Http::client()->get('https://remotive.com/api/remote-jobs')->throw()->json('jobs');

        return array_map(fn (RemotiveJob $j) => new FoundPosting(
            externalId: (string) $j->id,
            url: $j->url,
            title: $j->title,
            company: $j->companyName,
            location: 'Remote'.(filled($j->candidateRequiredLocation) ? " ({$j->candidateRequiredLocation})" : ''),
            description: Html::toMarkdown($j->description ?? ''),
            postedAt: $j->publicationDate !== null ? CarbonImmutable::parse($j->publicationDate) : null,
            tags: $j->tags,
        ), BoardJson::items($this->name(), RemotiveJob::class, $jobs));
    }
}
