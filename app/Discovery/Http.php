<?php

declare(strict_types=1);

namespace App\Discovery;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http as HttpClient;
use Throwable;

final class Http
{
    /** The longest Retry-After we wait for; a longer one is given up on, so a run never stalls. */
    public const MAX_RETRY_AFTER = 60;

    public const USER_AGENT = 'jobs-tracker/1.0 (personal job search)';

    public const TIMEOUT = 30;

    /**
     * A polite client for public job APIs: identifies itself, waits at most 30 s, tries twice.
     * A "too many requests" answer is retried after the wait the server asks for (Retry-After); other 4xx answers
     * are final.
     */
    public static function client(): PendingRequest
    {
        return HttpClient::withUserAgent(self::USER_AGENT)
            ->acceptJson()->timeout(self::TIMEOUT)
            ->retry(2, fn (int $attempt, mixed $e) => self::retryDelayMs($e), self::shouldRetry(...), throw: false);
    }

    /** A missing or refused answer (4xx other than 429) won't change when asked again. */
    private static function shouldRetry(Throwable $e): bool
    {
        $status = $e instanceof RequestException ? $e->response->status() : null;
        if ($status !== null && $status >= 400 && $status < 500 && $status !== 429) {
            return false;
        }
        $wait = self::retryAfter($e);

        return $wait === null || $wait <= self::MAX_RETRY_AFTER;
    }

    private static function retryDelayMs(mixed $e): int
    {
        return (self::retryAfter($e) ?? 2) * 1000;
    }

    /** Seconds from a Retry-After header in seconds (the date form is rare and treated as absent). */
    private static function retryAfter(mixed $e): ?int
    {
        $header = $e instanceof RequestException ? $e->response->header('Retry-After') : '';

        return ctype_digit($header) ? max(1, (int) $header) : null;
    }
}
