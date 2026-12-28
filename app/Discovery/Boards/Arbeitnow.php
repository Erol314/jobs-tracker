<?php

namespace App\Discovery\Boards;

use App\Discovery\BoardJson;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Discovery\Http;
use App\Discovery\Json\ArbeitnowJob;
use App\Discovery\PagedBoard;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;
use Throwable;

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

    /** Seconds between pages. */
    public const PAUSE = 1;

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
        return $this->fetchPages(fn () => false, $progress)['postings'];
    }

    public function fetchPages(Closure $seen, ?Closure $progress = null): array
    {
        $found = [];
        $oldest = CarbonImmutable::now()->subDays(self::MAX_AGE_DAYS);
        $url = self::URL;
        $page = 0;

        while ($url !== null && $page < self::MAX_PAGES) {
            $step = 'Reading Arbeitnow page '.($page + 1).' · '.count($found).' postings so far';
            $progress?->__invoke($step, $page / self::MAX_PAGES);
            if ($page > 0) {
                Sleep::for(self::PAUSE)->seconds();
            }
            $response = $this->page($url, $page === 0);
            if ($response === null) {
                Log::warning('Arbeitnow: refused page '.($page + 1).', keeping '.count($found).' postings');
                break;
            }
            $page++;

            $unseen = 0;
            $recent = 0;
            foreach (BoardJson::items($this->name(), ArbeitnowJob::class, $response->json('data')) as $j) {
                $posting = $this->posting($j);
                if (! isset($found[$posting->externalId]) && ! $seen($posting->externalId)) {
                    $unseen++;
                }
                $found[$posting->externalId] = $posting;
                if ($posting->postedAt === null || $posting->postedAt->gte($oldest)) {
                    $recent++;
                }
            }
            if ($unseen === 0 || $recent === 0) {
                break;
            }
            $next = $response->json('links.next');
            $url = is_string($next) ? $next : null;
        }

        return ['postings' => array_values($found), 'pages' => $page];
    }

    /** One page, or null when a later page was refused or failed (the first one throws: the run found nothing). */
    private function page(string $url, bool $first): ?Response
    {
        try {
            $response = Http::client()->get($url);
            $json = str_contains((string) $response->header('Content-Type'), 'json');
            if (! $json || in_array($response->status(), [403, 429, 503], true)) {
                throw new RuntimeException(
                    'Arbeitnow refused the request (too many requests or not JSON); try again later.'
                );
            }

            $data = $response->throw()->json('data');
            if (! is_array($data) || ! array_is_list($data)) {
                throw new RuntimeException('Arbeitnow answered without a list of jobs.');
            }

            return $response;
        } catch (Throwable $e) {
            if ($first) {
                throw $e;
            }

            return null;
        }
    }

    private function posting(ArbeitnowJob $j): FoundPosting
    {
        return new FoundPosting(
            externalId: $j->slug,
            url: $j->url,
            title: $j->title,
            company: $j->companyName,
            location: trim(($j->location ?? '').($j->remote ? ' (remote)' : '')) ?: null,
            description: Html::toMarkdown($j->description ?? ''),
            postedAt: $j->createdAt !== null ? CarbonImmutable::createFromTimestamp($j->createdAt) : null,
            tags: [...$j->tags, ...$j->jobTypes],
        );
    }
}
