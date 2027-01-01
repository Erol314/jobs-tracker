<?php

declare(strict_types=1);

namespace App\Discovery\Json;

/**
 * One job from 4dayweek.io/api/v2/jobs. The description is already Markdown. Nested keys are camelCase here too
 * (hires_worldwide fills hiresWorldwide).
 *
 * @phpstan-type Location array{
 *     country?: string|null,
 *     region?: string|null,
 *     continent?: string|null,
 *     workArrangement?: string|null,
 * }
 */
final readonly class FourDayWeekJob
{
    /**
     * @param  array{name?: string|null, hiresWorldwide?: bool|null, website?: string|null}|null  $company
     * @param  list<Location>  $locations
     * @param  list<array{name?: string|null}>  $stack
     */
    public function __construct(
        public string $id,
        public string $url,
        public string $title,
        public ?array $company = null,
        public array $locations = [],
        public ?string $description = null,
        public ?string $postedAt = null,
        public ?string $role = null,
        public array $stack = [],
    ) {}
}
