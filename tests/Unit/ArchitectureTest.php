<?php

declare(strict_types=1);
use App\Auth\EmailCode;
use App\Discovery\Discovery;
use App\Models\Profile;
use App\Support\PendingMigrations;

/*
 * The directions docs/ARCHITECTURE.md describes, held as tests: the web and console layers sit on top, models and
 * value types at the bottom. A failure here means a dependency now points the wrong way; move the code that needs
 * it up a layer instead of loosening the rule.
 */

/**
 * Every top-level namespace under app/ except the given ones, e.g. ['App\Assessment', 'App\Board', ...].
 *
 * @return list<string>
 */
function appNamespacesExcept(string ...$keep): array
{
    $dirs = glob(__DIR__.'/../../app/*', GLOB_ONLYDIR);
    $all = array_map(fn (string $dir) => 'App\\'.basename($dir), $dirs === false ? [] : $dirs);

    return array_values(array_diff($all, array_map(fn (string $k) => 'App\\'.$k, $keep)));
}

arch('php')->preset()->php();

// md5 and sha1 here only make cache keys and change-detection fingerprints, not anything secret. Profile's and
// Discovery's fingerprints are stored: another hash would make every job look checked under other settings.
arch('security')->preset()->security()->ignoring([
    EmailCode::class,
    Profile::class,
    Discovery::class,
    PendingMigrations::class,
]);

arch('enums depend on nothing else in the app')
    ->expect('App\Enums')
    ->not->toUse(appNamespacesExcept('Enums'));

arch('support code depends on nothing else in the app')
    ->expect('App\Support')
    ->not->toUse(appNamespacesExcept('Support'));

arch('models do not start jobs or reach into the web, console or MCP layers')
    ->expect('App\Models')
    ->not->toUse(['App\Jobs', 'App\Http', 'App\Console', 'App\Mcp', 'App\Providers']);

arch('only the web layer uses the web layer')
    ->expect('App\Http')
    ->toOnlyBeUsedIn('App\Http');

arch('nothing uses the console commands')
    ->expect('App\Console')
    ->toOnlyBeUsedIn('App\Console');
