<?php

namespace App\Discovery;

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
     * @return list<FoundPosting>
     */
    public function fetch(array $keywords): array;
}
