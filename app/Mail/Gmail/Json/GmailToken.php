<?php

declare(strict_types=1);

namespace App\Mail\Gmail\Json;

/** Google's answer from oauth2.googleapis.com/token. The refresh token comes only when the account is connected. */
final readonly class GmailToken
{
    public function __construct(
        public string $accessToken,
        public ?string $refreshToken = null,
        public string $scope = '',
        public int $expiresIn = 3600,
    ) {}
}
