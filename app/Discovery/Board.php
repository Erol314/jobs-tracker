<?php

declare(strict_types=1);

namespace App\Discovery;

use Closure;

/** A public job board API. Implementations only fetch and normalize; Discovery filters and stores. */
interface Board
{
    /** Stored as job_postings.source. */
    public function key(): string;

    public function name(): string;

    /** The board's own site, linked from the Sources page (their API terms ask for a link back). */
    public function homepage(): string;

    /**
     * @param  list<string>  $keywords  the owner's must-have keywords, for boards with a server-side search
     * @param  (Closure(string $step, float $fraction): void)|null  $progress  reports each request, 0..1
     * @return list<FoundPosting>
     */
    public function fetch(array $keywords, ?Closure $progress = null): array;
}
