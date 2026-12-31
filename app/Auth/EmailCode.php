<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * A 6-digit code sent to an email address: typing it in proves that the person at this browser reads that mailbox.
 * The session remembers the address, so a code works only in the browser that asked for it. The code itself is kept
 * as a keyed hash in the cache, for one use. Every refusal is a form error, so the page can say what to do next:
 * under "code" when another try makes sense, under "email" when a new code is needed.
 */
class EmailCode
{
    public const SIGN_IN = 'sign-in';

    public const CONFIRM = 'confirm';

    public const CHANGE_EMAIL = 'change-email';

    public const MINUTES = 10;

    public const TRIES = 5;

    public const RESEND_SECONDS = 30;

    /** From one IP address. */
    private const SENT_PER_HOUR = 10;

    /** To one address from anywhere: more than one person needs, few enough not to flood the owner's mailbox. */
    private const SENT_PER_HOUR_TO_ONE = 30;

    /** For one address from one IP: a stranger who guesses wrong locks out their own IP, not the owner. */
    private const WRONG_PER_DAY = 30;

    /** For one address from anywhere: keeps guessing from many IPs at 100 in a million a day. */
    private const WRONG_PER_DAY_FROM_ALL = 100;

    public function __construct(private readonly string $purpose) {}

    /** False without a mail server: Laravel then writes emails to the log file. */
    public static function reachesInbox(): bool
    {
        return config('mail.mailers.'.config('mail.default').'.transport') !== 'log';
    }

    /**
     * Sends a new code; the one before stops working. An address that must not get one ($deliver = false) goes
     * through the same steps, so the page does not tell strangers which address belongs to the owner.
     */
    public function send(string $email, bool $deliver = true): void
    {
        $asked = $this->asked();
        if ($asked !== null && $asked['email'] === $email && $this->age($asked) < self::RESEND_SECONDS) {
            return; // a double click: the code that was just sent still works
        }

        $limits = [$email => self::SENT_PER_HOUR_TO_ONE, 'ip '.request()->ip() => self::SENT_PER_HOUR];
        foreach ($limits as $who => $max) {
            $key = "email-code-sent:{$this->purpose}:".md5($who);
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
                $this->refuse('email', 'Too many codes were asked for. Try again in '
                    .$minutes.' '.Str::plural('minute', $minutes).'.');
            }
            RateLimiter::increment($key, 3600);
        }

        $id = (string) Str::uuid();
        if ($deliver) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $this->deliver($email, $code);
            Cache::put("email-code:{$id}", $this->hash($id, $email, $code), now()->addMinutes(self::MINUTES));
        }
        if ($asked !== null) {
            Cache::forget('email-code:'.$asked['id']);
        }
        session()->put($this->sessionKey(), ['id' => $id, 'email' => $email, 'at' => now()->timestamp]);
    }

    /** @return array{email: string, resendIn: int}|null the code this browser is waiting for */
    public function pending(): ?array
    {
        $asked = $this->asked();

        return $asked === null ? null
            : ['email' => $asked['email'], 'resendIn' => max(0, self::RESEND_SECONDS - $this->age($asked))];
    }

    /** The address that the code proves. */
    public function check(string $code): string
    {
        $asked = $this->asked() ?? $this->refuse('email', 'That code has expired. Get a new one.');
        ['id' => $id, 'email' => $email] = $asked;
        $wrong = [
            "email-code-wrong:{$this->purpose}:".md5($email.'|'.request()->ip()) => self::WRONG_PER_DAY,
            "email-code-wrong:{$this->purpose}:".md5($email) => self::WRONG_PER_DAY_FROM_ALL,
        ];
        foreach ($wrong as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $this->forget();
                $this->refuse('email', 'Too many wrong codes for this address today. Try again tomorrow.');
            }
        }

        // Counted before the look at the code, and in the cache: tries sent at the same moment count too.
        $try = RateLimiter::increment("email-code-tries:{$id}", self::MINUTES * 60);
        $hash = $try > self::TRIES ? null : Cache::get("email-code:{$id}");
        if (! is_string($hash) || ! hash_equals($hash, $this->hash($id, $email, $code))) {
            foreach (array_keys($wrong) as $key) {
                RateLimiter::increment($key, 86400);
            }
            if ($try >= self::TRIES) {
                $this->forget();
                $this->refuse('email', 'Too many wrong tries. Get a new code.');
            }
            $this->refuse('code', 'That is not the code. Check the digits, and the address above.');
        }
        if (! Cache::add("email-code-used:{$id}", true, now()->addMinutes(self::MINUTES))) {
            $this->refuse('email', 'That code was used already. Get a new one.');
        }
        $this->forget();
        foreach (array_keys($wrong) as $key) {
            RateLimiter::clear($key);
        }

        return $email;
    }

    private function deliver(string $email, string $code): void
    {
        try {
            Mail::to($email)->send(new CodeMail($code));
        } catch (Throwable $e) {
            report($e);
            $this->refuse('email', 'The email could not be sent. Check the MAIL_ lines in the .env file.');
        }
        if (! self::reachesInbox()) {
            $line = "Jobs Tracker: the code for {$email} is {$code}";
            error_log($line); // shows where the app was started
            Log::notice($line); // one line in storage/logs/laravel.log, for the grep the sign-in page offers
        }
    }

    private function forget(): void
    {
        Cache::forget('email-code:'.($this->asked()['id'] ?? ''));
        session()->forget($this->sessionKey());
    }

    /** @return array{id: string, email: string, at: int}|null */
    private function asked(): ?array
    {
        $asked = session($this->sessionKey());
        $id = data_get($asked, 'id');
        $email = data_get($asked, 'email');
        $at = data_get($asked, 'at');
        if (! is_string($id) || ! is_string($email) || ! is_int($at)) {
            return null;
        }
        $asked = ['id' => $id, 'email' => $email, 'at' => $at];

        return $this->age($asked) < self::MINUTES * 60 ? $asked : null;
    }

    /** @param array{id: string, email: string, at: int} $asked */
    private function age(array $asked): int
    {
        return (int) now()->timestamp - $asked['at'];
    }

    private function sessionKey(): string
    {
        return "email_code.{$this->purpose}";
    }

    private function hash(string $id, string $email, string $code): string
    {
        $digits = preg_replace('/\D/', '', $code) ?? '';

        return hash_hmac('sha256', "{$this->purpose}|{$id}|{$email}|{$digits}", (string) config('app.key'));
    }

    private function refuse(string $field, string $why): never
    {
        throw ValidationException::withMessages([$field => $why]);
    }
}
