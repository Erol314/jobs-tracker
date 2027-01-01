<?php

declare(strict_types=1);

use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;

/** All that a visitor may open. Every other route is private, a new one too, until it is added here. */
const PUBLIC_ROUTES = [
    '/', 'up', '.well-known/passkey-endpoints', 'storage/{path}',
    'login', 'login/code', 'login/code/check', 'passkeys/login', 'passkeys/login/options', 'two-factor-challenge',
    'forgot-password', 'reset-password', 'reset-password/{token}',
];

/** The route's address with each parameter filled in: the first value its pattern allows, or 1. */
function addressOf(RouteDefinition $route): string
{
    return '/'.preg_replace_callback('/{(\w+)\??}/', function (array $match) use ($route): string {
        $pattern = $route->wheres[$match[1]] ?? null;

        return is_string($pattern) ? explode('|', $pattern)[0] : '1';
    }, $route->uri());
}

it('sends a visitor to the sign-in page, whatever they ask for', function () {
    $open = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (in_array($route->uri(), PUBLIC_ROUTES, true) || str_starts_with($route->uri(), '_inertia/')) {
            continue;
        }
        $method = $route->methods()[0];
        $answer = $this->call($method, addressOf($route));
        if ($answer->headers->get('Location') !== route('login')) {
            $open[] = "{$method} {$route->uri()}: {$answer->getStatusCode()}";
        }
    }

    expect($open)->toBe([]);
});
