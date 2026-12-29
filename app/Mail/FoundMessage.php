<?php

declare(strict_types=1);

namespace App\Mail;

use Carbon\CarbonImmutable;

/** A message's metadata as the provider reports it; the body is fetched separately and never kept. */
final readonly class FoundMessage
{
    public function __construct(
        public string $id,
        public ?string $threadId,
        public ?string $fromName,
        public string $fromEmail,
        public ?string $subject,
        public ?string $snippet,
        public CarbonImmutable $receivedAt,
    ) {}
}
