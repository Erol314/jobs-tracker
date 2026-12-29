<?php

declare(strict_types=1);

namespace App\Mail\Gmail\Json;

/** One page of gmail/v1/users/me/messages: the IDs of the messages that match a search. */
final readonly class GmailMessageList
{
    /** @param  list<array{id: string}>  $messages */
    public function __construct(
        public array $messages = [],
        public ?string $nextPageToken = null,
    ) {}
}
