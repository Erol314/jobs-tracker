<?php

declare(strict_types=1);

namespace App\Mail;

use App\Mail\Gmail\GmailClient;
use App\Models\MailAccount;
use InvalidArgumentException;

/** The mail providers the app knows. To add one: implement MailProvider, list it here, add its connect flow. */
final class MailProviders
{
    /** @var array<string, class-string<MailProvider>> */
    public const ALL = [
        'gmail' => GmailClient::class,
    ];

    public static function get(string $key): MailProvider
    {
        $class = self::ALL[$key] ?? throw new InvalidArgumentException("Unknown mail provider: {$key}");

        return app($class);
    }

    public static function for(MailAccount $account): MailProvider
    {
        return self::get($account->provider);
    }
}
