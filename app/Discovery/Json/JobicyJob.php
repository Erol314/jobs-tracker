<?php

declare(strict_types=1);

namespace App\Discovery\Json;

/** One job from jobicy.com/api/v2/remote-jobs. Title and company name come HTML-escaped. */
final readonly class JobicyJob
{
    /** @param  list<string>  $jobIndustry */
    public function __construct(
        public int $id,
        public string $url,
        public string $jobTitle,
        public ?string $companyName = null,
        public ?string $jobGeo = null,
        public ?string $jobDescription = null,
        public ?string $jobExcerpt = null,
        public ?string $pubDate = null,
        public array $jobIndustry = [],
        public ?string $companySlug = null,
    ) {}
}
