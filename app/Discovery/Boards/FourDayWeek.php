<?php

declare(strict_types=1);

namespace App\Discovery\Boards;

use App\Discovery\FoundPosting;
use App\Discovery\Http;
use App\Discovery\Json\FourDayWeekJob;
use App\Discovery\PagedBoard;
use App\Discovery\PagedFeed;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\Response;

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

    #[\Override]
    public function key(): string
    {
        return 'fourdayweek';
    }

    #[\Override]
    public function name(): string
    {
        return '4dayweek.io';
    }

    #[\Override]
    public function homepage(): string
    {
        return 'https://4dayweek.io';
    }

    #[\Override]
    public function fetch(array $keywords, ?Closure $progress = null): array
    {
        return $this->fetchPages(fn () => false, $progress)['postings'];
    }

    #[\Override]
    public function fetchPages(Closure $seen, ?Closure $progress = null): array
    {
        $page = 1;

        return (new PagedFeed($this->name(), self::MAX_PAGES))->read(
            request: fn (?string $next) => Http::client()->get(self::URL, [
                'category' => 'engineering', 'work_arrangement' => 'remote', 'sort' => 'date',
                'limit' => 100, 'page' => (int) ($next ?? 1),
            ]),
            list: 'data',
            class: FourDayWeekJob::class,
            posting: $this->posting(...),
            next: function (Response $r) use (&$page): ?string {
                return $r->json('has_more') === true ? (string) ++$page : null;
            },
            // A new listing can appear up to LATE_DAYS late, behind jobs seen before: a page with nothing unseen
            // still leads deeper while its jobs are that young.
            deeper: fn (int $unseen, array $jobs) => ($unseen > 0 || PagedFeed::anyNewerThan($jobs, self::LATE_DAYS))
                && PagedFeed::anyNewerThan($jobs, self::MAX_AGE_DAYS),
            seen: $seen,
            progress: $progress,
        );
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
            tags: array_values(array_filter(
                [$j->role, ...array_map(fn (array $t) => $t['name'] ?? null, $j->stack)],
                filled(...),
            )),
            allowedCountries: $worldwide || $where === [] ? null : $where,
            workplace: 'remote',
            companyHints: self::websiteLabel($j->company['website'] ?? null),
        );
    }

    /**
     * The first label of the company's website, the name its job board most often goes by: https://www.acme.io → acme.
     *
     * @return list<string>
     */
    private static function websiteLabel(?string $website): array
    {
        $host = parse_url((string) $website, PHP_URL_HOST);
        $label = is_string($host) ? explode('.', (string) preg_replace('/^www\./i', '', strtolower($host)))[0] : '';

        return $label !== '' ? [$label] : [];
    }
}
