<?php

declare(strict_types=1);

use App\Http\Middleware\DemoMode;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HandlePostTooLarge;
use App\Http\Middleware\RefuseWithPendingMigrations;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'theme', 'wallpaper', 'sidebar_state']);
        $middleware->remove(ValidatePostSize::class);
        $middleware->prepend(RefuseWithPendingMigrations::class);
        $middleware->insertBeforeInGroup(
            'web',
            PreventRequestForgery::class,
            HandlePostTooLarge::class,
        );

        // Signs the demo visitor in, so before the auth check of the route (App\Demo\Demo)
        $middleware->prependToPriorityList(AuthenticatesRequests::class, DemoMode::class);
        $middleware->web(append: [
            DemoMode::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
