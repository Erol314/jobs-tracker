<?php

declare(strict_types=1);

namespace App\Discovery\Boards;

use App\Discovery\BoardJson;
use App\Discovery\FoundPosting;
use App\Discovery\GatesApply;
use App\Discovery\Html;
use App\Discovery\Http;
use App\Discovery\Json\HimalayasJob;
use App\Discovery\KeywordSearch;
use App\Models\AppSetting;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * himalayas.app: remote jobs, searched by keyword, newest first, 20 to a page. Its Apply button refuses anyone without
 * a permit for the countries it lists for a job (GatesApply).
 *
 * A keyword can match over a thousand jobs, so each search is read page by page with a pause between requests
 * (no API key shares one public allowance with every caller). A search stops at an empty page, a page with nothing
 * new to that search, a page whose jobs are all older than MAX_AGE_DAYS, or MAX_PAGES. The whole run stops at
 * TIME_BUDGET seconds, or when the server keeps refusing ("too many requests", HTML instead of JSON); what was read
 * so far is kept.
 */
class Himalayas implements GatesApply, KeywordSearch
{
    private const MAX_KEYWORDS = 5;

    public const MAX_PAGES = 25;

    public const MAX_AGE_DAYS = 30;

    /** Seconds between requests: the documented keyed limit is 60 a minute. */
    public const PAUSE = 1;

    /** Seconds for all searches together; the queued job is killed at 300. */
    public const TIME_BUDGET = 180;

    #[\Override]
    public function key(): string
    {
        return 'himalayas';
    }

    #[\Override]
    public function name(): string
    {
        return 'Himalayas';
    }

    #[\Override]
    public function homepage(): string
    {
        return 'https://himalayas.app/jobs';
    }

    #[\Override]
    public function fetch(array $keywords, ?Closure $progress = null): array
    {
        $found = [];
        $keywords = array_slice($keywords, 0, self::MAX_KEYWORDS);
        $deadline = CarbonImmutable::now()->addSeconds(self::TIME_BUDGET);
        $oldest = CarbonImmutable::now()->subDays(self::MAX_AGE_DAYS);
        $requests = 0;

        foreach ($keywords as $i => $keyword) {
            $seen = []; // per search: another keyword may already have found this page's jobs
            for ($page = 1; $page <= self::MAX_PAGES; $page++) {
                if (CarbonImmutable::now()->gte($deadline)) {
                    Log::warning('Himalayas: time budget used up, keeping '.count($found).' postings');

                    return array_values($found);
                }
                $step = 'Searching “'.$keyword.'” ('.($i + 1).' of '.count($keywords).'), page '.$page;
                $progress?->__invoke($step.' · '.count($found).' postings so far', $i / count($keywords));
                if ($requests++ > 0) {
                    Sleep::for(self::PAUSE)->seconds();
                }

                $jobs = $this->page($keyword, $page);
                if ($jobs === null) {
                    $this->refused($keyword, $page, count($found));

                    return array_values($found);
                }
                if (! $this->collect($jobs, $found, $seen, $oldest)) {
                    break;
                }
            }
        }

        return array_values($found);
    }

    /**
     * When the server refuses a page: with nothing found yet the run fails, otherwise what was read is kept.
     */
    private function refused(string $keyword, int $page, int $found): void
    {
        if ($found === 0) {
            throw new RuntimeException(
                'Himalayas refused the search (too many requests or not JSON); try again later.'
            );
        }
        Log::warning('Himalayas: refused on “'.$keyword.'” page '.$page.', keeping '.$found.' postings');
    }

    /**
     * Adds a page's jobs to $found. Whether the search should read the next page: not when the page had nothing new
     * to this search ($seen) or held only jobs older than $oldest.
     *
     * @param  list<HimalayasJob>  $jobs
     * @param  array<string, FoundPosting>  $found
     * @param  array<string, true>  $seen
     */
    private function collect(array $jobs, array &$found, array &$seen, CarbonImmutable $oldest): bool
    {
        $new = 0;
        $recent = 0;
        foreach ($jobs as $j) {
            $posting = $this->posting($j);
            $found[$posting->externalId] = $posting;
            if (! isset($seen[$posting->externalId])) {
                $seen[$posting->externalId] = true;
                $new++;
            }
            if ($posting->postedAt === null || $posting->postedAt->gte($oldest)) {
                $recent++;
            }
        }

        return $new > 0 && $recent > 0;
    }

    /**
     * One page of a search, or null when the server refused it or answered without a list of jobs.
     *
     * @return list<HimalayasJob>|null
     */
    private function page(string $keyword, int $page): ?array
    {
        /** @var Response $response */
        $response = self::client(AppSetting::current()->himalayas_api_key)
            ->get('https://himalayas.app/jobs/api/search', ['q' => $keyword, 'sort' => 'recent', 'page' => $page]);
        if ($response->status() === 401) {
            throw new RuntimeException(
                'Himalayas no longer accepts your API key. Replace or remove it on this page.'
            );
        }
        $json = str_contains($response->header('Content-Type'), 'json');
        if (in_array($response->status(), [429, 503], true) || ! $json) {
            return null;
        }
        $jobs = $response->throw()->json('jobs');

        return is_array($jobs) && array_is_list($jobs)
            ? BoardJson::items($this->name(), HimalayasJob::class, $jobs)
            : null;
    }

    /** The shared client, with the owner's free API key when they added one (Sources page). */
    private static function client(?string $key): PendingRequest
    {
        return filled($key) ? Http::client()->withToken($key) : Http::client();
    }

    /**
     * Whether Himalayas accepts a key: one cheap search with it. Null when Himalayas could not be asked.
     */
    public static function acceptsKey(string $key): ?bool
    {
        $status = self::client($key)->retry(1, throw: false)
            ->get('https://himalayas.app/jobs/api/search', ['q' => 'php'])->status();

        return match (true) {
            $status === 401, $status === 403 => false,
            $status >= 200 && $status < 300 => true,
            default => null,
        };
    }

    private function posting(HimalayasJob $j): FoundPosting
    {
        $regions = $j->locationRestrictions;

        return new FoundPosting(
            externalId: $j->guid,
            url: filled($j->applicationLink) ? $j->applicationLink : $j->guid,
            title: $j->title,
            company: $j->companyName,
            location: 'Remote'.($regions !== [] ? ' ('.implode(', ', $regions).')' : ', worldwide'),
            description: Html::toMarkdown($j->description ?? $j->excerpt ?? ''),
            postedAt: $j->pubDate !== null ? CarbonImmutable::createFromTimestamp($j->pubDate) : null,
            tags: $j->categories,
            allowedCountries: $regions,
            companyHints: filled($j->companySlug) ? [strtolower($j->companySlug)] : [],
        );
    }
}
