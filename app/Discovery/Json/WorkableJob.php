<?php

declare(strict_types=1);

namespace App\Discovery\Json;

/**
 * One job from apply.workable.com/api/v1/widget/accounts/{token}?details=true. Older accounts give city, state and
 * country on the job instead of a locations list.
 *
 * @phpstan-type Location array{
 *     city?: string|null,
 *     region?: string|null,
 *     country?: string|null,
 *     countryCode?: string|null,
 *     hidden?: bool|null,
 * }
 */
final readonly class WorkableJob
{
    /** @param  list<Location>|null  $locations */
    public function __construct(
        public string $shortcode,
        public string $title,
        public ?string $url = null,
        public ?string $shortlink = null,
        public bool $telecommuting = false,
        public ?array $locations = null,
        public ?string $city = null,
        public ?string $state = null,
        public ?string $country = null,
        public ?string $description = null,
        public ?string $publishedOn = null,
        public ?string $createdAt = null,
        public ?string $department = null,
        public ?string $employmentType = null,
    ) {}

    /**
     * The job's locations, or the one its city, state and country make.
     *
     * @return list<Location>
     */
    public function locations(): array
    {
        return $this->locations
            ?? [['city' => $this->city, 'countryCode' => null, 'country' => $this->country, 'region' => $this->state]];
    }
}
