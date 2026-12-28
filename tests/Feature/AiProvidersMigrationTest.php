<?php

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('migrates legacy app_settings to ai_providers and restores them cleanly on down()', function () {
    $migration = require database_path('migrations/2026_12_29_000000_create_ai_providers_table.php');

    // Start from the pre-migration schema.
    $migration->down();
    expect(Schema::hasTable('ai_providers'))->toBeFalse()
        ->and(Schema::hasColumn('app_settings', 'claude_api_key'))->toBeTrue()
        ->and(Schema::hasColumn('app_settings', 'claude_cli_path'))->toBeTrue()
        ->and(Schema::hasColumn('job_assessments', 'provider_id'))->toBeFalse();

    $encryptedKey = Crypt::encryptString('sk-ant-legacy-secret');
    DB::table('app_settings')->delete();
    DB::table('app_settings')->insert([
        'claude_api_key' => $encryptedKey,
        'default_model' => 'claude-sonnet-5-5',
        'recheck_model' => 'claude-opus-5-5',
        'max_assessments_per_day' => 120,
        'assessment_mode' => 'claude_code',
        'claude_cli_path' => '/usr/local/bin/claude',
        'auto_check_new_jobs' => true,
        'claude_code_batch_size' => 15,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Run up() and verify the data migrated cleanly.
    $migration->up();

    $settings = DB::table('app_settings')->first();
    $provider = DB::table('ai_providers')->where('id', $settings->active_provider_id)->first();
    $paths = json_decode((string) $settings->agent_cli_paths, true);

    expect($provider)->not->toBeNull()
        ->and($provider->type)->toBe('anthropic')
        ->and($provider->name)->toBe('Anthropic')
        ->and(Crypt::decryptString($provider->api_key))->toBe('sk-ant-legacy-secret')
        ->and($provider->default_model)->toBe('claude-sonnet-5-5')
        ->and($provider->recheck_model)->toBe('claude-opus-5-5')
        ->and($settings->assessment_mode)->toBe('agent_cli')
        ->and($paths)->toBe(['claude_code' => '/usr/local/bin/claude'])
        ->and(Schema::hasColumn('job_assessments', 'provider_id'))->toBeTrue()
        ->and(Schema::hasColumn('app_settings', 'claude_api_key'))->toBeFalse()
        ->and(Schema::hasColumn('app_settings', 'claude_cli_path'))->toBeFalse();

    // Run down() and verify everything is restored losslessly.
    $migration->down();

    $restored = DB::table('app_settings')->first();
    expect(Crypt::decryptString($restored->claude_api_key))->toBe('sk-ant-legacy-secret')
        ->and($restored->default_model)->toBe('claude-sonnet-5-5')
        ->and($restored->recheck_model)->toBe('claude-opus-5-5')
        ->and($restored->assessment_mode)->toBe('claude_code')
        ->and($restored->claude_cli_path)->toBe('/usr/local/bin/claude');

    // Leave schema migrated forward for subsequent tests.
    $migration->up();
});
