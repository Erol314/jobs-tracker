<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Themes;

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

/** A theme without a dark look, or null when there is none. */
function lightOnlyTheme(): ?string
{
    $theme = collect(Themes::all())->search(fn (array $modes) => ! in_array('dark', $modes, true));

    return is_string($theme) ? $theme : null;
}

it('keeps a theme without a dark look light', function () {
    $this->withUnencryptedCookie('theme', (string) lightOnlyTheme())
        ->withUnencryptedCookie('appearance', 'dark')
        ->get('/settings/appearance')
        ->assertDontSee('class="dark"', false);
})->skip(fn () => lightOnlyTheme() === null, 'no light-only theme');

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
