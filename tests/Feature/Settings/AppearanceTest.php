<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Themes;
use App\Support\Wallpapers;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('wears the default theme without a theme stylesheet', function () {
    $this->get('/settings/appearance')
        ->assertOk()
        ->assertSee('data-theme="default"', false)
        ->assertDontSee('data-theme-css', false);
});

// Any theme folder will do: the tests must not break when one is added or removed.

it('sends the picked theme and only its stylesheet', function () {
    $theme = (string) array_key_first(Themes::all());

    $this->withUnencryptedCookie('theme', $theme)
        ->get('/settings/appearance')
        ->assertSee("data-theme=\"{$theme}\"", false)
        ->assertSee('data-theme-css', false);
})->skip(fn () => Themes::all() === [], 'no theme folders');

/** A theme whose one look is $mode, or null when there is none. */
function onlyModeTheme(string $mode): ?string
{
    $theme = collect(Themes::all())->search(fn (array $modes) => $modes === [$mode]);

    return is_string($theme) ? $theme : null;
}

it('keeps a theme without a dark look light', function () {
    $this->withUnencryptedCookie('theme', (string) onlyModeTheme('light'))
        ->withUnencryptedCookie('appearance', 'dark')
        ->get('/settings/appearance')
        ->assertDontSee('class="dark"', false);
})->skip(fn () => onlyModeTheme('light') === null, 'no light-only theme');

it('keeps a theme without a light look dark, whatever the owner or the system picks', function (string $appearance) {
    $this->withUnencryptedCookie('theme', (string) onlyModeTheme('dark'))
        ->withUnencryptedCookie('appearance', $appearance)
        ->get('/settings/appearance')
        ->assertSee('class="dark"', false)
        ->assertSee("appearance === 'system' && false", false);
})->with(['light', 'system'])->skip(fn () => onlyModeTheme('dark') === null, 'no dark-only theme');

it('falls back to the default theme for a name that is no theme folder', function (string $cookie) {
    $this->withUnencryptedCookie('theme', $cookie)
        ->get('/settings/appearance')
        ->assertSee('data-theme="default"', false)
        ->assertDontSee('data-theme-css', false);
})->with(['gone', '../css/app', 'default']);

it('tells the settings page where every theme stylesheet is', function () {
    $this->get('/settings/appearance')
        ->assertInertia(fn ($page) => $page
            ->component('settings/Appearance')
            ->where('stylesheets', fn ($sheets) => array_keys($sheets->all()) === array_keys(Themes::all())));
});

/** A theme that shows a wallpaper, or null when there is none. */
it('puts the default wallpaper on a theme that shows one, before any pick', function () {
    $default = (string) array_key_first(Wallpapers::presets());

    $this->withUnencryptedCookie('theme', (string) wallpaperTheme())
        ->get('/settings/appearance')
        ->assertSee('--app-wallpaper-light: url('.asset("wallpapers/{$default}/light.svg"), false)
        ->assertSee('--app-wallpaper-dark: url('.asset("wallpapers/{$default}/dark.svg"), false)
        ->assertSee('--app-wallpaper-frost-light: url('.asset("wallpapers/{$default}/frost-light.svg"), false);
})->skip(fn () => wallpaperTheme() === null || Wallpapers::presets() === [], 'no wallpaper theme or preset');

it('puts the picked wallpaper on, and none for the theme\'s own', function () {
    $last = (string) array_key_last(Wallpapers::presets());

    $this->withUnencryptedCookie('theme', (string) wallpaperTheme())
        ->withUnencryptedCookie('wallpaper', $last)
        ->get('/settings/appearance')
        ->assertSee(asset("wallpapers/{$last}/light.svg"), false);

    $this->withUnencryptedCookie('theme', (string) wallpaperTheme())
        ->withUnencryptedCookie('wallpaper', Wallpapers::NONE)
        ->get('/settings/appearance')
        ->assertDontSee('--app-wallpaper-light', false);
})->skip(fn () => wallpaperTheme() === null || Wallpapers::presets() === [], 'no wallpaper theme or preset');

it('puts no wallpaper on a theme that shows none', function () {
    $this->withUnencryptedCookie('wallpaper', (string) array_key_first(Wallpapers::presets()))
        ->get('/settings/appearance')
        ->assertDontSee('--app-wallpaper-light', false);
});

it('falls back to the default wallpaper for a name that is no preset', function (string $cookie) {
    expect(Wallpapers::pick($cookie))->toBe(array_key_first(Wallpapers::presets()) ?? Wallpapers::NONE);
})->with(['gone', '../../.env', '']);

it('tells the settings page every preset and the current pick', function () {
    $this->withUnencryptedCookie('wallpaper', Wallpapers::NONE)
        ->get('/settings/appearance')
        ->assertInertia(fn ($page) => $page
            ->where('wallpaper', Wallpapers::NONE)
            ->where('wallpapers', fn ($list) => collect($list)->pluck('id')->all()
                === array_keys(Wallpapers::presets())));
});
