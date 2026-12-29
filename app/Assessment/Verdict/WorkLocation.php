<?php

declare(strict_types=1);

namespace App\Assessment\Verdict;

/** Where a hybrid or on-site job is worked. */
final readonly class WorkLocation
{
    /** @param  string|null  $country  an ISO code, as the schema asks; any case */
    public function __construct(
        public ?string $city = null,
        public ?string $country = null,
    ) {}

    /** The country code in capitals, or null when none was given. */
    public function countryCode(): ?string
    {
        return $this->country !== null && $this->country !== '' ? strtoupper($this->country) : null;
    }

    /** @return array{city: string|null, country: string|null} */
    public function toArray(): array
    {
        return ['city' => $this->city, 'country' => $this->country];
    }
}
