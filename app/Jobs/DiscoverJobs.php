<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Discovery\Boards;
use App\Discovery\Discovery;
use App\Models\JobBoard;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Fetches one job board. Failures are recorded on the board (Sources page), not retried. */
class DiscoverJobs implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public string $board) {}

    /**
     * Queue a fetch and show it as waiting at once, so the page can follow it. Not named queue(): Laravel calls a
     * job's queue() method, when it has one, to push it.
     */
    public static function queueFetch(JobBoard $board): void
    {
        if (! $board->isActive()) {
            $board->setStatus(JobBoard::QUEUED, 'Waiting for the queue worker', 0);
        }
        self::dispatch($board->key);
    }

    public function uniqueId(): string
    {
        return $this->board;
    }

    public function handle(Discovery $discovery): void
    {
        $discovery->run(Boards::get($this->board));
    }
}
