<?php

namespace App\Auth;

use App\Models\AppSetting;
use App\Models\CvVersion;
use App\Models\MailAccount;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The install's only account. Jobs, CV, salary, keys and mail belong to the install and not to a user, so whoever
 * signs in sees all of them. That is why there is never a second account.
 */
class OwnerAccount
{
    /** Whether the person at the sign-in page may become the owner: there is none, and nothing private to find. */
    public static function open(): bool
    {
        return ! User::exists() && ! self::dataLeftBehind();
    }

    /** Deleting the account keeps the install's data. The next owner then has to come from the terminal. */
    public static function dataLeftBehind(): bool
    {
        return CvVersion::exists() || MailAccount::exists()
            || Profile::whereNotNull('residence_country')->orWhereNotNull('cv_text')->exists()
            || AppSetting::whereNotNull('claude_api_key')->orWhereNotNull('himalayas_api_key')
                ->orWhereNotNull('google_client_secret')->exists();
    }

    public static function withEmail(string $email): ?User
    {
        return User::whereRaw('lower(email) = ?', [Str::lower($email)])->first();
    }

    /** Null when the install has an owner already. Without a password, the owner signs in with emailed codes. */
    public static function create(string $email, ?string $name = null, ?string $password = null): ?User
    {
        return Cache::lock('create-owner', 10)->block(5, function () use ($email, $name, $password) {
            if (User::exists()) {
                return null;
            }
            $user = new User([
                'name' => $name ?? self::nameFrom($email),
                'email' => Str::lower($email),
                'password' => $password,
            ]);
            // Proven by the code, or typed in by the person who runs the app.
            $user->forceFill(['email_verified_at' => now()])->save();

            return $user;
        });
    }

    /** A first guess, for the corner of the page. Settings → Profile changes it. */
    private static function nameFrom(string $email): string
    {
        return Str::of($email)->before('@')->before('+')->replace('.', ' ')->headline()->toString();
    }
}
