<?php

declare(strict_types=1);

namespace App\Discovery\Json;

/**
 * One posting from api.lever.co/v0/postings (a plain list, no envelope). createdAt is in milliseconds.
 *
 * @phpstan-type Categories array{
 *     location?: string|null,
 *     allLocations?: list<string>,
 *     department?: string|null,
 *     team?: string|null,
 *     commitment?: string|null,
 * }
 */
final readonly class LeverPosting
{
    /**
     * @param  Categories  $categories
     * @param  list<array{text?: string|null, content?: string|null}>  $lists
     */
    public function __construct(
        public string $id,
        public string $text,
        public string $hostedUrl,
        public array $categories = [],
        public ?string $country = null,
        public ?string $workplaceType = null,
        public ?int $createdAt = null,
        public ?string $description = null,
        public array $lists = [],
        public ?string $additional = null,
    ) {}
}
