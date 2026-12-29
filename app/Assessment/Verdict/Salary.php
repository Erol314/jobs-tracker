<?php

declare(strict_types=1);

namespace App\Assessment\Verdict;

/** The salary range the posting gives, if any. */
final readonly class Salary
{
    public function __construct(
        public ?int $min = null,
        public ?int $max = null,
        public ?string $currency = null,
        public ?string $period = null,
    ) {}

    /** @return array{min: int|null, max: int|null, currency: string|null, period: string|null} */
    public function toArray(): array
    {
        return ['min' => $this->min, 'max' => $this->max, 'currency' => $this->currency, 'period' => $this->period];
    }
}
