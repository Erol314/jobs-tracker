<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;

/** For actions that ask for the password in their own form: an account without one confirms with a code instead. */
class ConfirmWithoutPassword
{
    public function __construct(private readonly RequirePassword $confirm) {}

    /** @param  Closure(Request): mixed  $next */
    public function handle(Request $request, Closure $next): mixed
    {
        return $request->user()?->password !== null ? $next($request) : $this->confirm->handle($request, $next);
    }
}
