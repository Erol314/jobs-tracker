<?php

namespace App\Discovery\Boards;

use App\Discovery\Board;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Discovery\Http;
use Carbon\CarbonImmutable;
use Closure;

/** himalayas.app: remote jobs. Searched once per keyword (20 newest matches each). */
class Himalayas implements Board
{
    private const MAX_KEYWORDS = 5;

    public function key(): string
    {
        return 'himalayas';
    }

    public function name(): string
    {
        return 'Himalayas';
    }

    public function homepage(): string
    {
        return 'https://himalayas.app/jobs';
    }

    public function fetch(array $keywords, ?Closure $progress = null): array
    {
        $found = [];
        $keywords = array_slice($keywords, 0, self::MAX_KEYWORDS);
        foreach ($keywords as $i => $keyword) {
            $progress?->__invoke('Searching “'.$keyword.'” ('.($i + 1).' of '.count($keywords).') · '.count($found).' postings so far', $i / count($keywords));
            $jobs = Http::client()->get('https://himalayas.app/jobs/api/search', ['q' => $keyword])->throw()->json('jobs') ?? [];
            foreach ($jobs as $j) {
                $regions = $j['locationRestrictions'] ?? [];
                $found[$j['guid']] = new FoundPosting(
                    externalId: $j['guid'],
                    url: $j['applicationLink'] ?: $j['guid'],
                    title: $j['title'],
                    company: $j['companyName'] ?? null,
                    location: 'Remote'.($regions ? ' ('.implode(', ', $regions).')' : ', worldwide'),
                    description: Html::toText($j['description'] ?? $j['excerpt'] ?? ''),
                    postedAt: isset($j['pubDate']) ? CarbonImmutable::createFromTimestamp((int) $j['pubDate']) : null,
                    tags: $j['categories'] ?? [],
                    allowedCountries: $regions,
                );
            }
        }

        return array_values($found);
    }
}
