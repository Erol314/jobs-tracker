<?php

declare(strict_types=1);

namespace App\Discovery\Boards;

use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Discovery\Http;
use App\Discovery\Json\ArbeitnowJob;
use App\Discovery\PagedBoard;
use App\Discovery\PagedFeed;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\Response;

/**
 * arbeitnow.com: every trade, mostly in Germany, remote and on-site; about 1,500 new jobs a day, 300 to a page, and
 * no search (it ignores search, tags and remote). Page 1 covers only about a day and the pages are not strictly
 * sorted by date, so each run follows links.next with a pause between requests, until a page with nothing that
 * earlier runs did not see, a page whose jobs are all older than MAX_AGE_DAYS, MAX_PAGES, or a refusal (Cloudflare
 * answers HTML after about 17 quick requests); what was read so far is kept.
 */
class Arbeitnow implements PagedBoard
{
    private const URL = 'https://www.arbeitnow.com/api/job-board-api';

    public const MAX_PAGES = 15;

    public const MAX_AGE_DAYS = 14;

    #[\Override]
    public function key(): string
    {
        return 'arbeitnow';
    }

    #[\Override]
    public function name(): string
    {
        return 'Arbeitnow';
    }

    #[\Override]
    public function homepage(): string
    {
        return 'https://www.arbeitnow.com';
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
            request: fn (?string $next) => Http::client()->get($next ?? self::URL),
            list: 'data',
            class: ArbeitnowJob::class,
            posting: $this->posting(...),
            next: fn (Response $r) => is_string($link = $r->json('links.next')) ? $link : null,
            deeper: fn (int $unseen, array $page) => $unseen > 0 && PagedFeed::anyNewerThan($page, self::MAX_AGE_DAYS),
            seen: $seen,
            progress: $progress,
        );
    }

    private function posting(ArbeitnowJob $j): FoundPosting
    {
        return new FoundPosting(
            externalId: $j->slug,
            url: $j->url,
            title: $j->title,
            company: $j->companyName,
            location: Text::orNull(trim(($j->location ?? '').($j->remote ? ' (remote)' : ''))),
            description: Html::toMarkdown($j->description ?? ''),
            postedAt: $j->createdAt !== null ? CarbonImmutable::createFromTimestamp($j->createdAt) : null,
            tags: [...$j->tags, ...$j->jobTypes],
        );
    }
}
