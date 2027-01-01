<?php

declare(strict_types=1);

namespace App\Discovery\Json;

/** One job in a Rippling board's list (api.rippling.com/platform/api/ats/v1/board/<slug>/jobs): no description. */
final readonly class RipplingItem
{
    /** @param  array{label?: string|null}  $workLocation */
    public function __construct(
        public string $uuid,
        public string $name,
        public string $url,
        public array $workLocation = [],
    ) {}
}
