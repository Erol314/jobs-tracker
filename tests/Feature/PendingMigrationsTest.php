<?php

declare(strict_types=1);

use App\Support\PendingMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

// Drops the clean-check stamps too: a stamp only says "ask again when the migrations folder changes".
$forget = function () {
    DB::table('migrations')->where('migration', '2026_12_29_300000_add_blocked_at_to_companies')->delete();
    File::delete(File::glob(storage_path('framework/migrations-checked-*')));
};

it('finds no pending migration on a migrated database', function () {
    expect(PendingMigrations::names())->toBe([]);
    $this->get('/login')->assertOk();
});

it('refuses pages while a migration has not run', function () use ($forget) {
    $forget();

    $this->withoutExceptionHandling();
    expect(fn () => $this->get('/login'))
        ->toThrow(RuntimeException::class, 'misses 1 migration(s): 2026_12_29_300000_add_blocked_at_to_companies');
});

it('refuses the app commands but not migrate while a migration has not run', function () use ($forget) {
    $forget();

    expect(fn () => $this->artisan('jobs:discover')->run())->toThrow(RuntimeException::class, 'php artisan migrate');
    $this->artisan('migrate:status')->assertSuccessful();
});

it('asks the database again only once the migrations folder changes', function () {
    File::delete(File::glob(storage_path('framework/migrations-checked-*')));
    PendingMigrations::refuse();
    DB::table('migrations')->where('migration', '2026_12_29_300000_add_blocked_at_to_companies')->delete();

    PendingMigrations::refuse(); // the stamp still matches: no query
    touch(database_path('migrations'), time() + 5);
    clearstatcache();

    expect(fn () => PendingMigrations::refuse())->toThrow(RuntimeException::class, 'misses 1 migration(s)');
});
