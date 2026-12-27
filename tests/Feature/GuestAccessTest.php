<?php

use Illuminate\Support\Facades\Route;

/** All that a visitor may open. Every other route is private, a new one too, until it is added here. */
const PUBLIC_ROUTES = [
    '/', 'up', '.well-known/passkey-endpoints', 'storage/{path}',
    'login', 'login/code', 'login/code/check', 'passkeys/login', 'passkeys/login/options', 'two-factor-challenge',
    'forgot-password', 'reset-password', 'reset-password/{token}',
];

it('sends a visitor to the sign-in page, whatever they ask for', function () {
    $open = [];
    foreach (Route::getRoutes() as $route) {
        if (in_array($route->uri(), PUBLIC_ROUTES, true) || str_starts_with($route->uri(), '_inertia/')) {
            continue;
        }
        $method = $route->methods()[0];
        $answer = $this->call($method, '/'.preg_replace('/{[^}]+}/', '1', $route->uri()));
        if ($answer->headers->get('Location') !== route('login')) {
            $open[] = "{$method} {$route->uri()}: {$answer->status()}";
        }
    }

    expect($open)->toBe([]);
});
