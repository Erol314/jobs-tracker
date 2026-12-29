<?php

declare(strict_types=1);

namespace App\Discovery;

use Closure;

/** A board read page by page, deeper until a page holds nothing that earlier runs have not seen. */
interface PagedBoard extends Board
{
    /**
     * @param  Closure(string $externalId): bool  $seen  whether an earlier run already saw the posting
     * @param  (Closure(string $step, float $fraction): void)|null  $progress
     * @return array{postings: list<FoundPosting>, pages: int}
     */
    public function fetchPages(Closure $seen, ?Closure $progress = null): array;
}
