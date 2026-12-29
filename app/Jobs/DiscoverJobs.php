<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Discovery\Boards;
use App\Discovery\Discovery;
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

    public function uniqueId(): string
    {
        return $this->board;
    }

    public function handle(Discovery $discovery): void
    {
        $discovery->run(Boards::get($this->board));
    }
}
