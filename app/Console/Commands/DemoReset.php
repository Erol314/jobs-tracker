<?php

namespace App\Console\Commands;

use Database\Seeders\DemoSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds the demo database (connection "demo", database/demo.sqlite) with sample data, for videos and screenshots
 * of the app that can be shared without showing the owner's CV, salary or jobs. Only that connection is touched.
 * Serve it with DB_CONNECTION=demo (see docs/WORKFLOW.md); scripts/demo/record.mjs does both.
 */
#[Signature('demo:reset')]
#[Description('Rebuild the demo database (database/demo.sqlite) with sample data')]
class DemoReset extends Command
{
    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Not in production.');

            return self::FAILURE;
        }

        $path = (string) config('database.connections.demo.database');
        if (! is_file($path)) {
            touch($path);
        }

        $this->call('migrate:fresh', ['--database' => 'demo', '--force' => true]);

        // The seeder works through the models, which use the default connection: point it at the demo one meanwhile.
        $default = config('database.default');
        config(['database.default' => 'demo']);
        try {
            $this->call('db:seed', ['--class' => DemoSeeder::class, '--database' => 'demo', '--force' => true]);
        } finally {
            config(['database.default' => $default]);
            DB::purge('demo');
        }

        $this->info('Demo database ready: log in as '.DemoSeeder::EMAIL.' / '.DemoSeeder::PASSWORD);

        return self::SUCCESS;
    }
}
