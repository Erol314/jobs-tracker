<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\PendingMigrations;
use Closure;
use Illuminate\Http\Request;

/** No page or tool call runs on a database that misses a migration: see PendingMigrations. */
final class RefuseWithPendingMigrations
{
    /** @param  Closure(Request): mixed  $next */
    public function handle(Request $request, Closure $next): mixed
    {
        PendingMigrations::refuse();

        return $next($request);
    }
}
