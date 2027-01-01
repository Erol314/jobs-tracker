<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/** scripts/widths/pages.json: the pages `npm run widths` opens, and the GET routes it leaves out, with why. */
function widthCheckList(): array
{
    $json = (string) file_get_contents(base_path('scripts/widths/pages.json'));
    /** @var array{pages: list<array{uri: string}>, skip: array<string, string>} $list */
    $list = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

    return $list;
}

it('opens every page in the width check, or says why not', function () {
    $list = widthCheckList();
    $listed = [...array_column($list['pages'], 'uri'), ...array_keys($list['skip'])];
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => in_array('GET', $route->methods(), true))
        ->map(fn ($route): string => $route->uri())
        ->reject(fn (string $uri): bool => str_starts_with($uri, '_inertia/')) // dev tools, local only
        ->values();

    expect($routes->diff($listed)->values()->all())->toBe([])
        ->and(collect($listed)->diff($routes)->values()->all())->toBe([]);
});
