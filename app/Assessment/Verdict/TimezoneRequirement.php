<?php

declare(strict_types=1);

namespace App\Assessment\Verdict;

/** The working hours the posting asks for, as a UTC offset range (UTC-5 to UTC+1 is -5 to 1). */
final readonly class TimezoneRequirement
{
    public function __construct(
        public int|float|null $utcFrom = null,
        public int|float|null $utcTo = null,
        public ?string $quote = null,
    ) {}

    /** @return array{utc_from: int|float|null, utc_to: int|float|null, quote: string|null} */
    public function toArray(): array
    {
        return ['utc_from' => $this->utcFrom, 'utc_to' => $this->utcTo, 'quote' => $this->quote];
    }
}
