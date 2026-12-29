<?php

declare(strict_types=1);

namespace App\Discovery\Json;

/** One job from remotive.com/api/remote-jobs. */
final readonly class RemotiveJob
{
    /** @param  list<string>  $tags */
    public function __construct(
        public int $id,
        public string $url,
        public string $title,
        public ?string $companyName = null,
        public ?string $candidateRequiredLocation = null,
        public ?string $description = null,
        public ?string $publicationDate = null,
        public array $tags = [],
    ) {}
}
