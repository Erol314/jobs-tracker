<?php

declare(strict_types=1);

namespace App\Discovery\Json;

/**
 * One job from api.ashbyhq.com/posting-api/job-board.
 *
 * @phpstan-type Address array{postalAddress?: array{addressCountry?: string|null}|null}
 */
final readonly class AshbyJob
{
    /**
     * @param  Address|null  $address
     * @param  list<array{location?: string|null, address?: Address|null}>  $secondaryLocations
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $jobUrl,
        public bool $isListed = true,
        public ?string $location = null,
        public ?array $address = null,
        public array $secondaryLocations = [],
        public ?string $descriptionHtml = null,
        public ?string $descriptionPlain = null,
        public ?string $publishedAt = null,
        public ?string $department = null,
        public ?string $employmentType = null,
        public ?string $workplaceType = null,
        public ?bool $isRemote = null,
    ) {}
}
