<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Discovery\Boards;
use App\Discovery\Discovery;
use App\Jobs\DiscoverJobs;
use App\Models\JobBoard;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('jobs:discover {board? : One board key; all enabled boards when omitted} {--now : Run here instead of on the queue}')]
#[Description('Fetch new postings from the job boards')]
class DiscoverJobsCommand extends Command
{
    public function handle(Discovery $discovery): int
    {
        $board = $this->argument('board');
        $keys = is_string($board) && $board !== ''
            ? [$board]
            : array_values(array_filter(array_keys(Boards::all()), fn (string $key) => JobBoard::for($key)->enabled));

        foreach ($keys as $key) {
            if (! $this->option('now')) {
                DiscoverJobs::queueFetch(JobBoard::for($key));
                $this->line("Queued {$key}.");

                continue;
            }
            try {
                $r = $discovery->run(Boards::get($key));
                $this->info("{$key}: {$r['found']} fetched, {$r['matched']} match your keywords, {$r['added']} new.");
            } catch (Throwable $e) {
                $this->error("{$key}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
