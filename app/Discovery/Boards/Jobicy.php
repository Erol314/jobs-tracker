<?php

namespace App\Discovery\Boards;

use App\Discovery\BoardJson;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Discovery\Http;
use App\Discovery\Json\JobicyJob;
use App\Discovery\PagedBoard;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;
use Throwable;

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

    /** Seconds between pages. */
    public const PAUSE = 1;

    public function key(): string
    {
        return 'jobicy';
    }

    public function name(): string
    {
        return 'Jobicy';
    }

    public function homepage(): string
    {
        return 'https://jobicy.com';
    }

    public function fetch(array $keywords, ?Closure $progress = null): array
    {
        return $this->fetchPages(fn () => false, $progress)['postings'];
    }

    public function fetchPages(Closure $seen, ?Closure $progress = null): array
    {
        $found = [];
        $cursor = null;
        $page = 0;

        while ($page < self::MAX_PAGES) {
            $progress?->__invoke(
                'Reading Jobicy page '.($page + 1).' · '.count($found).' postings so far', $page / self::MAX_PAGES
            );
            if ($page > 0) {
                Sleep::for(self::PAUSE)->seconds();
            }
            $response = $this->page($cursor, $page === 0);
            if ($response === null) {
                Log::warning('Jobicy: refused page '.($page + 1).', keeping '.count($found).' postings');
                break;
            }
            $page++;

            $unseen = 0;
            foreach (BoardJson::items($this->name(), JobicyJob::class, $response->json('jobs')) as $j) {
                $posting = $this->posting($j);
                if (! isset($found[$posting->externalId]) && ! $seen($posting->externalId)) {
                    $unseen++;
                }
                $found[$posting->externalId] = $posting;
            }
            $next = $response->json('nextCursor');
            $cursor = is_string($next) ? $next : null;
            if ($unseen === 0 || ! filled($cursor)) {
                break;
            }
        }

        return ['postings' => array_values($found), 'pages' => $page];
    }

    /** One page, or null when a later page was refused or failed (the first one throws: the run found nothing). */
    private function page(?string $cursor, bool $first): ?Response
    {
        try {
            $response = Http::client()->get(self::URL, array_filter([
                'industry' => 'engineering', 'count' => 100, 'cursor' => $cursor,
            ]));
            $json = str_contains((string) $response->header('Content-Type'), 'json');
            if (! $json || in_array($response->status(), [403, 429, 503], true)) {
                throw new RuntimeException(
                    'Jobicy refused the request (too many requests or not JSON); try again later.'
                );
            }

            $jobs = $response->throw()->json('jobs');
            if (! is_array($jobs) || ! array_is_list($jobs)) {
                throw new RuntimeException('Jobicy answered without a list of jobs.');
            }

            return $response;
        } catch (Throwable $e) {
            if ($first) {
                throw $e;
            }

            return null;
        }
    }

    private function posting(JobicyJob $j): FoundPosting
    {
        // jobGeo: "USA", "Canada,  USA", "Europe", "Anywhere": countries, or regions left for Claude to judge.
        $where = array_values(array_filter(array_map('trim', explode(',', $j->jobGeo ?? ''))));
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
        );
    }
}
