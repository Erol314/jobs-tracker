<?php

declare(strict_types=1);

namespace App\Mail\Gmail\Json;

/** One message from gmail/v1/users/me/messages/{id}. internalDate is milliseconds since 1970, sent as a string. */
final readonly class GmailMessage
{
    public function __construct(
        public string $id,
        public string $threadId,
        public string $snippet = '',
        public string $internalDate = '0',
        public GmailPart $payload = new GmailPart,
    ) {}
}
