<?php

declare(strict_types=1);

namespace App\Discovery\Json;

/** One job from himalayas.app/jobs/api/search. pubDate is a Unix timestamp; guid is the job's page. */
final readonly class HimalayasJob
{
    /**
     * @param  list<string>  $locationRestrictions  countries a hire may live in; empty for worldwide
     * @param  list<string>  $categories
     */
    public function __construct(
        public string $guid,
        public string $title,
        public ?string $applicationLink = null,
        public ?string $companyName = null,
        public array $locationRestrictions = [],
        public ?string $description = null,
        public ?string $excerpt = null,
        public ?int $pubDate = null,
        public array $categories = [],
        public ?string $companySlug = null,
    ) {}
}
