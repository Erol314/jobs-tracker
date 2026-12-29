<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

use Illuminate\Support\Facades\DB;

trait OnDemoDatabase
{
    /**
     * Seeders and states work through the models, which use the default connection: point it at the demo one meanwhile.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function onDemoDatabase(callable $work): mixed
    {
        $default = config('database.default');
        config(['database.default' => 'demo']);
        try {
            return $work();
        } finally {
            config(['database.default' => $default]);
            DB::purge('demo');
        }
    }
}
