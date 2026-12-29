<?php

declare(strict_types=1);

namespace App\Discovery\Json;

/**
 * One job from boards-api.greenhouse.io. The board lists jobs without content, departments and offices; a job read
 * on its own has them.
 */
final readonly class GreenhouseJob
{
    /**
     * @param  array{name?: string|null}|null  $location
     * @param  list<array{name?: string|null}>  $offices
     * @param  list<array{name?: string|null}>  $departments
     */
    public function __construct(
        public int $id,
        public string $absoluteUrl,
        public string $title,
        public ?string $companyName = null,
        public ?array $location = null,
        public array $offices = [],
        public array $departments = [],
        public ?string $content = null,
        public ?string $firstPublished = null,
        public ?string $updatedAt = null,
    ) {}

    /** When the job went up, or was last changed when Greenhouse doesn't say. */
    public function published(): ?string
    {
        return $this->firstPublished ?? $this->updatedAt;
    }
}
