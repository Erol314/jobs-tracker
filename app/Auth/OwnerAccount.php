<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * The install's only account. Jobs, CV, salary, keys and mail belong to the install and not to a user, so whoever
 * signs in sees all of them. That is why there is never a second account.
 */
class OwnerAccount
{
    public static function withEmail(string $email): ?User
    {
        return User::whereRaw('lower(email) = ?', [Str::lower($email)])->first();
    }
}
