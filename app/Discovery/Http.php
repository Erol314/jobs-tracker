<?php

namespace App\Discovery;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http as HttpClient;

final class Http
{
    /** A polite client for public job APIs: identifies itself, waits at most 30 s, retries twice. */
    public static function client(): PendingRequest
    {
        return HttpClient::withUserAgent('jobs-tracker/1.0 (personal job search)')
            ->acceptJson()->timeout(30)->retry(2, 2000, throw: false);
    }
}
