<?php

namespace App\Discovery\Boards;

use App\Discovery\BoardJson;
use App\Discovery\FoundPosting;
use App\Discovery\Http;
use App\Discovery\Json\FourDayWeekJob;
use App\Discovery\PagedBoard;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;
use Throwable;

/**
 * 4dayweek.io: an official, documented API (https://4dayweek.io/openapi.yaml), no key, 60 requests a minute. Asked
 * for remote engineering jobs only, newest first, 100 to a page: about 150 new a day, mostly US. Despite the name,
 * most jobs are a full week with some perk (schedule_type). A new listing can take up to 48 hours to appear, so it
 * may land behind jobs earlier runs saw: a run reads on until a page with nothing unseen that is also older than
 * LATE_DAYS, a page whose jobs are all older than MAX_AGE_DAYS, the last page, MAX_PAGES, or a refusal; what was read
 * so far is kept.
 */
class FourDayWeek implements PagedBoard
{
    private const URL = 'https://4dayweek.io/api/v2/jobs';

    public const MAX_PAGES = 10;

    public const MAX_AGE_DAYS = 14;

    public const LATE_DAYS = 2;

    /** Seconds between pages. */
    public const PAUSE = 1;

    public function key(): string
    {
        return 'fourdayweek';
    }

    public function name(): string
    {
        return '4dayweek.io';
    }

    public function homepage(): string
    {
        return 'https://4dayweek.io';
    }

    public function fetch(array $keywords, ?Closure $progress = null): array
    {
        return $this->fetchPages(fn () => false, $progress)['postings'];
    }

    public function fetchPages(Closure $seen, ?Closure $progress = null): array
    {
        $found = [];
        $oldest = CarbonImmutable::now()->subDays(self::MAX_AGE_DAYS);
        $late = CarbonImmutable::now()->subDays(self::LATE_DAYS);
        $page = 0;

        while ($page < self::MAX_PAGES) {
            $progress?->__invoke(
                'Reading 4dayweek.io page '.($page + 1).' · '.count($found).' postings so far', $page / self::MAX_PAGES
            );
            if ($page > 0) {
                Sleep::for(self::PAUSE)->seconds();
            }
            $response = $this->page($page + 1);
            if ($response === null) {
                Log::warning('4dayweek.io: refused page '.($page + 1).', keeping '.count($found).' postings');
                break;
            }
            $page++;

            $unseen = 0;
            $recent = 0;
            $settled = true; // every job on the page is older than LATE_DAYS
            foreach (BoardJson::items($this->name(), FourDayWeekJob::class, $response->json('data')) as $j) {
                $posting = $this->posting($j);
                if (! isset($found[$posting->externalId]) && ! $seen($posting->externalId)) {
                    $unseen++;
                }
                $found[$posting->externalId] = $posting;
                if ($posting->postedAt === null || $posting->postedAt->gte($oldest)) {
                    $recent++;
                }
                if ($posting->postedAt === null || $posting->postedAt->gte($late)) {
                    $settled = false;
                }
            }
            if (($unseen === 0 && $settled) || $recent === 0 || $response->json('has_more') !== true) {
                break;
            }
        }

        return ['postings' => array_values($found), 'pages' => $page];
    }

    /** One page, or null when a later page was refused or failed (the first one throws: the run found nothing). */
    private function page(int $page): ?Response
    {
        try {
            $response = Http::client()->get(self::URL, [
                'category' => 'engineering', 'work_arrangement' => 'remote', 'sort' => 'date',
                'limit' => 100, 'page' => $page,
            ]);
            $json = str_contains((string) $response->header('Content-Type'), 'json');
            if (! $json || in_array($response->status(), [403, 429, 503], true)) {
                throw new RuntimeException(
                    '4dayweek.io refused the request (too many requests or not JSON); try again later.'
                );
            }

            $data = $response->throw()->json('data');
            if (! is_array($data) || ! array_is_list($data)) {
                throw new RuntimeException('4dayweek.io answered without a list of jobs.');
            }

            return $response;
        } catch (Throwable $e) {
            if ($page === 1) {
                throw $e;
            }

            return null;
        }
    }

    private function posting(FourDayWeekJob $j): FoundPosting
    {
        // Where a remote hire may live: the remote entries (a job can also list offices), country or else region.
        $where = [];
        foreach ($j->locations as $l) {
            $place = $l['country'] ?? $l['region'] ?? $l['continent'] ?? '';
            $remote = ($l['workArrangement'] ?? 'remote') === 'remote';
            if ($remote && $place !== '' && ! in_array($place, $where, true)) {
                $where[] = $place;
            }
        }
        $worldwide = ($j->company['hiresWorldwide'] ?? false) === true;

        return new FoundPosting(
            externalId: $j->id,
            url: $j->url,
            title: $j->title,
            company: $j->company['name'] ?? null,
            location: 'Remote'.match (true) {
                $worldwide => ', worldwide',
                $where !== [] => ' ('.implode(', ', $where).')',
                default => '',
            },
            description: $j->description ?? '', // already Markdown
            postedAt: $j->postedAt !== null ? CarbonImmutable::parse($j->postedAt) : null,
            tags: array_values(array_filter([$j->role, ...array_map(fn (array $t) => $t['name'] ?? null, $j->stack)])),
            allowedCountries: $worldwide || $where === [] ? null : $where,
            workplace: 'remote',
        );
    }
}
