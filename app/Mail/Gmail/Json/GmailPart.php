<?php

declare(strict_types=1);

namespace App\Mail\Gmail\Json;

/** A MIME part of a Gmail message: its headers, its base64url body, and the parts nested in it. */
final readonly class GmailPart
{
    /**
     * @param  list<array{name: string, value: string}>  $headers
     * @param  array{data?: string}  $body
     * @param  list<GmailPart>  $parts
     */
    public function __construct(
        public string $mimeType = '',
        public array $headers = [],
        public array $body = [],
        public array $parts = [],
    ) {}

    /** The first header with this name (any case), or null. */
    public function header(string $name): ?string
    {
        foreach ($this->headers as $header) {
            if (strcasecmp($header['name'], $name) === 0) {
                return $header['value'];
            }
        }

        return null;
    }
}
