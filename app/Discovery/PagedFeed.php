<?php

declare(strict_types=1);

namespace App\Discovery;

use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;
use Throwable;

/**
 * Reads a board that serves its latest postings page by page (Arbeitnow, 4dayweek.io, Jobicy), deeper until a page
 * brings nothing new. The board says only what is its own: how to ask for a page, where the postings and the next
 * page are in the answer, how one posting reads, and when going deeper is still worth it. The rest is here, once:
 * the pause between pages, progress, checking each answer and each posting, and keeping what was read when a later
 * page is refused (the first one failing fails the run: it found nothing).
 */
final readonly class PagedFeed
{
    /** Seconds between pages. */
    public const PAUSE = 1;

    public function __construct(
        private string $board,
        private int $maxPages,
    ) {}

    /**
     * @template T of object
     *
     * @param  Closure(?string $next): Response  $request  asks for a page: null for the first, then what $next gave
     * @param  string  $list  where the postings are in the answer, e.g. 'data'
     * @param  class-string<T>  $class  one posting, checked by BoardJson
     * @param  Closure(T): FoundPosting  $posting
     * @param  Closure(Response): ?string  $next  the next page's cursor, link or number; null when there is none
     * @param  Closure(int $unseen, list<FoundPosting> $page): bool  $deeper  whether the page was worth reading on from
     * @param  Closure(string $externalId): bool  $seen  whether an earlier run already saw the posting
     * @param  (Closure(string $step, float $fraction): void)|null  $progress
     * @return array{postings: list<FoundPosting>, pages: int}
     */
    public function read(
        Closure $request,
        string $list,
        string $class,
        Closure $posting,
        Closure $next,
        Closure $deeper,
        Closure $seen,
        ?Closure $progress = null,
    ): array {
        $found = [];
        $cursor = null;
        $page = 0;

        while ($page < $this->maxPages) {
            $progress?->__invoke(
                "Reading {$this->board} page ".($page + 1).' · '.count($found).' postings so far',
                $page / $this->maxPages,
            );
            if ($page > 0) {
                Sleep::for(self::PAUSE)->seconds();
            }
            $response = $this->page($request, $cursor, $list, $page === 0);
            if ($response === null) {
                Log::warning("{$this->board}: refused page ".($page + 1).', keeping '.count($found).' postings');
                break;
            }
            $page++;

            $unseen = 0;
            $postings = [];
            foreach (BoardJson::items($this->board, $class, $response->json($list)) as $item) {
                $p = $posting($item);
                if (! isset($found[$p->externalId]) && ! $seen($p->externalId)) {
                    $unseen++;
                }
                $found[$p->externalId] = $p;
                $postings[] = $p;
            }
            $cursor = $next($response);
            if ($cursor === null || ! $deeper($unseen, $postings)) {
                break;
            }
        }

        return ['postings' => array_values($found), 'pages' => $page];
    }

    /**
     * Whether a page still holds postings newer than $days days: one without a date counts as new.
     *
     * @param  list<FoundPosting>  $page
     */
    public static function anyNewerThan(array $page, int $days): bool
    {
        $oldest = now()->subDays($days);

        return collect($page)->contains(fn (FoundPosting $p) => $p->postedAt === null || $p->postedAt->gte($oldest));
    }

    /**
     * One answer, checked: JSON, not refused, with a list of postings. Null when a later page fails; the first one
     * throws.
     *
     * @param  Closure(?string $next): Response  $request
     */
    private function page(Closure $request, ?string $cursor, string $list, bool $first): ?Response
    {
        try {
            $response = $request($cursor);
            $json = str_contains($response->header('Content-Type'), 'json');
            if (! $json || in_array($response->status(), [403, 429, 503], true)) {
                throw new RuntimeException(
                    "{$this->board} refused the request (too many requests or not JSON); try again later."
                );
            }
            $items = $response->throw()->json($list);
            if (! is_array($items) || ! array_is_list($items)) {
                throw new RuntimeException("{$this->board} answered without a list of jobs.");
            }

            return $response;
        } catch (Throwable $e) {
            if ($first) {
                throw $e;
            }

            return null;
        }
    }
}
