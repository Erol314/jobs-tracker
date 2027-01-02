<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Demo\Demo;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

/**
 * In the public demo (DEMO_MODE): every visitor is the demo user, signed in without a password, and the routes
 * Demo::REFUSED lists answer with a toast that says why, instead of running. Does nothing outside the demo.
 */
class DemoMode
{
    /** @param  Closure(Request): mixed  $next */
    public function handle(Request $request, Closure $next): mixed
    {
        if (! Demo::on()) {
            return $next($request);
        }

        if (! Auth::check() && ($user = User::query()->first()) !== null) {
            Auth::login($user, remember: true);
        }

        $why = Demo::refuses($request->route()?->getName(), $request->filled('url') && ! $request->filled('text'));
        if ($why === null) {
            return $next($request);
        }

        Inertia::flash('toast', ['type' => 'error',
            'message' => __('Not in the demo: it :why. Run your own copy to use it.', ['why' => $why])]);

        return back(303);
    }
}
