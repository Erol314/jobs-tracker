<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;

/** For actions that ask for the password in their own form: an account without one confirms with a code instead. */
class ConfirmWithoutPassword extends RequirePassword
{
    /**
     * @param  Request  $request
     * @param  string|null  $redirectToRoute
     * @param  string|int|null  $passwordTimeoutSeconds
     */
    public function handle($request, Closure $next, $redirectToRoute = null, $passwordTimeoutSeconds = null): mixed
    {
        return $request->user()?->password !== null ? $next($request)
            : parent::handle($request, $next, $redirectToRoute, $passwordTimeoutSeconds);
    }
}
