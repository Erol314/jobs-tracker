<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->demoFile = tempFile('demo-db-');
    config(['database.connections.demo.database' => $this->demoFile]);
});

afterEach(function () {
    DB::purge('demo');
    @unlink($this->demoFile);
});

it('fills the demo database with sample data and leaves the main one alone', function () {
    $owner = User::factory()->create();
    $default = config('database.default');

    $this->artisan('demo:reset')->assertSuccessful();

    $demo = DB::connection('demo');
    expect(User::sole()->is($owner))->toBeTrue()
        ->and(config('database.default'))->toBe($default)
        ->and($demo->table('users')->pluck('email')->all())->toBe([DemoSeeder::EMAIL])
        ->and($demo->table('cv_versions')->whereNotNull('details')->whereNotNull('keyword_suggestions')->count())->toBe(1)
        ->and($demo->table('profiles')->value('residence_country'))->toBe('RS')
        ->and($demo->table('job_postings')->count())->toBe(6)
        ->and($demo->table('job_assessments')->orderBy('eligibility')->pluck('eligibility')->unique()->values()->all())
        ->toBe(['eligible', 'likely', 'not_eligible', 'unclear']);
});

it('refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('demo:reset')->assertFailed();

    expect(filesize($this->demoFile))->toBe(0);
});
