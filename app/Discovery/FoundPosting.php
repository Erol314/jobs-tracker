<?php

declare(strict_types=1);

namespace App\Discovery;

use Carbon\CarbonImmutable;

/** One posting as a board returned it, normalized. */
final readonly class FoundPosting
{
    /**
     * @param  list<string>  $tags
     * @param  list<string>|null  $allowedCountries  country names the job is limited to; null when the board doesn't say
     * @param  'remote'|'hybrid'|'onsite'|null  $workplace  how the job is worked; null when the board doesn't say
     * @param  list<array{city: string|null, country: string|null}>  $places  where it is worked (ISO country codes)
     * @param  list<string>  $companyHints  names the company's job board may go by (its website, the board's slug)
     */
    public function __construct(
        public string $externalId,
        public string $url,
        public string $title,
        public ?string $company,
        public ?string $location,
        public string $description,
        public ?CarbonImmutable $postedAt,
        public array $tags = [],
        public ?array $allowedCountries = null,
        public ?string $workplace = null,
        public array $places = [],
        public array $companyHints = [],
    ) {}

    /** Title and tags: a keyword here says what the job is, not just what it mentions. */
    public function headline(): string
    {
        return $this->title."\n".implode(' ', $this->tags);
    }

    /** The text the keyword filter looks at. */
    public function searchText(): string
    {
        return $this->title."\n".implode(' ', $this->tags)."\n".$this->description;
    }
}
