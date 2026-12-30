<?php

declare(strict_types=1);

namespace App\Activity;

use Illuminate\Support\Facades\DB;

/** Whether anything works through the queue: without `composer dev` running, nothing in the background gets done. */
final class QueueWorker
{
    /** A running worker looks for work every two seconds. */
    private const PATIENCE = 20;

    /** Work is ready on this queue (the main one) and nobody takes it, nor is busy with something else from it. */
    public static function missing(?string $queue = null): bool
    {
        if (config('queue.default') !== 'database') {
            return false;
        }
        $jobs = fn () => DB::table(config()->string('queue.connections.database.table'))
            ->where('queue', $queue ?? config()->string('queue.connections.database.queue'));

        return $jobs()->whereNull('reserved_at')
            ->where('available_at', '<', now()->subSeconds(self::PATIENCE)->timestamp)->exists()
            && $jobs()->whereNotNull('reserved_at')->doesntExist();
    }
}
