<?php

namespace App\Mail\Gmail;

use Carbon\CarbonImmutable;

/** A message's metadata as Gmail reports it; the body is fetched separately and never kept. */
final readonly class GmailMessage
{
    public function __construct(
        public string $id,
        public string $threadId,
        public ?string $fromName,
        public string $fromEmail,
        public ?string $subject,
        public ?string $snippet,
        public CarbonImmutable $receivedAt,
    ) {}
}
