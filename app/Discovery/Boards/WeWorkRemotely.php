<?php

declare(strict_types=1);

namespace App\Discovery\Boards;

use App\Discovery\Board;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Discovery\Http;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;

/**
 * weworkremotely.com: the oldest remote board; companies pay to post. Read from its RSS feeds for the back-end and
 * full-stack categories (about a month of jobs, ~300 together), two requests a run.
 *
 * Where a job is open: `country` lists the countries ("🇨🇦 Canada and 🇺🇸 United States of America") when the company
 * gave them; `region` is coarser ("USA Only", "Europe Only") and says "Anywhere in the World" even for many jobs
 * limited by `country`, so it is used only when `country` is empty.
 */
class WeWorkRemotely implements Board
{
    public const FEEDS = ['remote-back-end-programming-jobs', 'remote-full-stack-programming-jobs'];

    #[\Override]
    public function key(): string
    {
        return 'weworkremotely';
    }

    #[\Override]
    public function name(): string
    {
        return 'We Work Remotely';
    }

    #[\Override]
    public function homepage(): string
    {
        return 'https://weworkremotely.com';
    }

    #[\Override]
    public function fetch(array $keywords, ?Closure $progress = null): array
    {
        $found = [];
        foreach (self::FEEDS as $i => $feed) {
            $progress?->__invoke('Downloading the We Work Remotely feed '.($i + 1).' of '.count(self::FEEDS), $i / 2);
            $body = Http::client()->get("https://weworkremotely.com/categories/{$feed}.rss")->throw()->body();
            $xml = @simplexml_load_string($body);
            if ($xml === false || ! isset($xml->channel)) {
                throw new RuntimeException('We Work Remotely sent something that is not an RSS feed; try again later.');
            }
            foreach ($xml->channel->item ?? [] as $item) {
                $posting = $this->posting($item);
                $found[$posting->externalId] = $posting;
            }
        }

        return array_values($found);
    }

    private function posting(SimpleXMLElement $item): FoundPosting
    {
        // "Company: Job title"
        $parts = array_map('trim', explode(': ', trim((string) $item->title), 2));
        [$company, $title] = count($parts) === 2 ? $parts : [null, $parts[0]];
        $where = self::countries((string) $item->country);
        $region = trim((string) $item->region);
        if ($where === [] && $region !== '' && $region !== 'Anywhere in the World') {
            $where = [preg_replace('/\s+Only$/i', '', $region) ?? $region];
        }
        $guid = (string) $item->guid;
        $url = $guid !== '' ? $guid : (string) strtok((string) $item->link, '?');

        return new FoundPosting(
            externalId: $url,
            url: $url,
            title: $title,
            company: $company,
            location: 'Remote'.($where !== [] ? ' ('.implode(', ', $where).')' : ', worldwide'),
            description: Html::toMarkdown((string) $item->description),
            postedAt: filled((string) $item->pubDate) ? CarbonImmutable::parse((string) $item->pubDate) : null,
            tags: array_values(
                array_filter([(string) $item->category, ...self::split((string) $item->skills)], filled(...)),
            ),
            allowedCountries: $where !== [] ? $where : null,
            workplace: 'remote',
        );
    }

    /**
     * "🇩🇪 Germany, 🇨🇾 Cyprus, and 🇦🇲 Armenia" → ["Germany", "Cyprus", "Armenia"]. Split on the flags, since a name
     * can itself hold "and" (United Kingdom of Great Britain and Northern Ireland).
     *
     * @return list<string>
     */
    private static function countries(string $text): array
    {
        $names = [];
        foreach (Str::of($text)->split('/[\x{1F1E6}-\x{1F1FF}]{2}/u') as $piece) {
            $name = trim((string) preg_replace('/[\s,]+and\s*$/', '', $piece), " ,\u{A0}");
            if ($name !== '') {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * "Docker, Java, and REST APIs" → ["Docker", "Java", "REST APIs"].
     *
     * @return list<string>
     */
    private static function split(string $list): array
    {
        $items = Str::of($list)->trim()->split('/\s*,\s*(?:and\s+)?|\s+and\s+/')->all();

        return array_values(array_filter(array_map('trim', $items), fn (string $s) => $s !== ''));
    }
}
