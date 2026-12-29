<?php

declare(strict_types=1);

namespace App\Discovery\Json;

/** One job from remoteok.com/api. The id comes as a string of digits; epoch is a Unix timestamp. */
final readonly class RemoteOkJob
{
    /** @param  list<string>  $tags */
    public function __construct(
        public int|string $id,
        public string $url,
        public string $position,
        public ?string $company = null,
        public ?string $location = null,
        public ?string $description = null,
        public ?int $epoch = null,
        public array $tags = [],
    ) {}
}
