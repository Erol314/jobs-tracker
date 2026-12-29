<?php

declare(strict_types=1);

namespace App\Discovery\Json;

/** One page of apply.workable.com/api/v3/accounts/{token}/jobs: each job's work mode, read for the workplace. */
final readonly class WorkableModesPage
{
    /** @param  list<array{shortcode?: string|null, workplace?: string|null}>  $results */
    public function __construct(
        public array $results = [],
        public ?string $nextPage = null,
    ) {}
}
