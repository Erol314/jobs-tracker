<?php

namespace App\Models;

use App\Jobs\DiscoverJobs;
use Illuminate\Database\Eloquent\Model;

/** Run state of one job board; the board's fetcher is App\Discovery\Boards::get($key). */
class JobBoard extends Model
{
    public const IDLE = 'idle';

    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    /** A run that reports nothing for this long crashed (worker killed); show the board as idle again. */
    private const STALE_MINUTES = 10;

    protected $guarded = ['id'];

    protected $attributes = ['enabled' => true, 'status' => self::IDLE];

    #[\Override]
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean', 'last_run_at' => 'datetime', 'last_found' => 'integer', 'last_matched' => 'integer',
            'last_added' => 'integer', 'last_pages' => 'integer', 'progress' => 'array',
            'status_changed_at' => 'datetime',
        ];
    }

    public static function for(string $key): self
    {
        return self::firstOrCreate(['key' => $key]);
    }

    /** Queue a fetch and show it as waiting at once, so the page can follow it. */
    public function queueFetch(): void
    {
        if (! $this->isActive()) {
            $this->setStatus(self::QUEUED, 'Waiting for the queue worker', 0);
        }
        DiscoverJobs::dispatch($this->key);
    }

    public function setStatus(string $status, ?string $step = null, ?int $percent = null): void
    {
        $this->update([
            'status' => $status,
            'progress' => $step === null ? null : ['step' => $step, 'percent' => $percent ?? 0],
            'status_changed_at' => now(),
        ]);
    }

    public function isActive(): bool
    {
        return $this->status !== self::IDLE
            && $this->updated_at?->gt(now()->subMinutes(self::STALE_MINUTES)) === true;
    }
}
