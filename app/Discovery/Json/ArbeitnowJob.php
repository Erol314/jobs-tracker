<?php

declare(strict_types=1);

namespace App\Discovery\Json;

/** One job from arbeitnow.com/api/job-board-api. created_at is a Unix timestamp. */
final readonly class ArbeitnowJob
{
    /**
     * @param  list<string>  $tags
     * @param  list<string>  $jobTypes
     */
    public function __construct(
        public string $slug,
        public string $url,
        public string $title,
        public ?string $companyName = null,
        public ?string $location = null,
        public bool $remote = false,
        public ?string $description = null,
        public ?int $createdAt = null,
        public array $tags = [],
        public array $jobTypes = [],
    ) {}
}
