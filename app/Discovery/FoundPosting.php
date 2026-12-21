<?php

namespace App\Discovery;

use Carbon\CarbonImmutable;

/** One posting as a board returned it, normalized. */
final readonly class FoundPosting
{
    /** @param list<string> $tags */
    public function __construct(
        public string $externalId,
        public string $url,
        public string $title,
        public ?string $company,
        public ?string $location,
        public string $description,
        public ?CarbonImmutable $postedAt,
        public array $tags = [],
    ) {}

    /** The text the keyword filter looks at. */
    public function searchText(): string
    {
        return $this->title."\n".implode(' ', $this->tags)."\n".$this->description;
    }
}
