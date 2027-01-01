<?php

declare(strict_types=1);

namespace App\Discovery\Boards;

use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Discovery\Http;
use App\Discovery\Json\JobicyJob;
use App\Discovery\PagedBoard;
use App\Discovery\PagedFeed;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\Response;

/**
 * jobicy.com: an official API (https://jobi.cy/apidocs), no key. Asked for engineering jobs only, newest first, 100 to
 * a page, following nextCursor; the feed holds only the last 7 days, about 40 engineering jobs a day. A run reads on
 * until a page with nothing earlier runs did not see, the last page, MAX_PAGES, or a refusal; what was read so far is
 * kept. Its terms: credit Jobicy with a link, and send applicants to the job URL the feed gives.
 */
class Jobicy implements PagedBoard
{
    private const URL = 'https://jobicy.com/api/jobs';

    public const MAX_PAGES = 10;

    #[\Override]
    public function key(): string
    {
        return 'jobicy';
    }

    #[\Override]
    public function name(): string
    {
        return 'Jobicy';
    }

    #[\Override]
    public function homepage(): string
    {
        return 'https://jobicy.com';
    }

    #[\Override]
    public function fetch(array $keywords, ?Closure $progress = null): array
    {
        return $this->fetchPages(fn () => false, $progress)['postings'];
    }

    #[\Override]
    public function fetchPages(Closure $seen, ?Closure $progress = null): array
    {
        return (new PagedFeed($this->name(), self::MAX_PAGES))->read(
            request: fn (?string $cursor) => Http::client()->get(self::URL, array_filter([
                'industry' => 'engineering', 'count' => 100, 'cursor' => $cursor,
            ], filled(...))),
            list: 'jobs',
            class: JobicyJob::class,
            posting: $this->posting(...),
            next: fn (Response $r) => filled($cursor = $r->json('nextCursor')) && is_string($cursor) ? $cursor : null,
            deeper: fn (int $unseen) => $unseen > 0,
            seen: $seen,
            progress: $progress,
        );
    }

    private function posting(JobicyJob $j): FoundPosting
    {
        // jobGeo: "USA", "Canada,  USA", "Europe", "Anywhere": countries, or regions left for Claude to judge.
        $where = array_values(array_filter(array_map('trim', explode(',', $j->jobGeo ?? '')), filled(...)));
        $worldwide = in_array('Anywhere', $where, true);

        return new FoundPosting(
            externalId: (string) $j->id,
            url: $j->url,
            title: html_entity_decode($j->jobTitle, ENT_QUOTES),
            company: $j->companyName !== null ? html_entity_decode($j->companyName, ENT_QUOTES) : null,
            location: 'Remote'.match (true) {
                $worldwide => ', worldwide',
                $where !== [] => ' ('.implode(', ', $where).')',
                default => '',
            },
            description: Html::toMarkdown($j->jobDescription ?? $j->jobExcerpt ?? ''),
            postedAt: $j->pubDate !== null ? CarbonImmutable::parse($j->pubDate) : null,
            tags: $j->jobIndustry,
            allowedCountries: $worldwide || $where === [] ? null : $where,
            workplace: 'remote',
            companyHints: filled($j->companySlug) ? [strtolower($j->companySlug)] : [],
        );
    }
}
