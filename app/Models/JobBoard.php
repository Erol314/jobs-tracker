<?php

declare(strict_types=1);

namespace App\Models;

use App\Jobs\DiscoverJobs;
use Illuminate\Database\Eloquent\Model;

/**
 * Run state of one job board; the board's fetcher is App\Discovery\Boards::get($key).
 *
 * @property array{step: string, percent: int}|null $progress
 */
class JobBoard extends Model
{
    public const IDLE = 'idle';

    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    /**
     * How often the schedule fetches every board (routes/console.php). Remotive asks for at most 4 requests a day, so
     * this stays at 6 or more.
     */
    public const EVERY_HOURS = 6;

    /** A run that reports nothing for this long crashed (worker killed); show the board as idle again. */
    private const STALE_MINUTES = 10;

    #[\Override]
    protected $guarded = ['id'];

    #[\Override]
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

    /** Fetched without an error within the last schedule cycle: fetching it again now would mostly find nothing new. */
    public function isFresh(): bool
    {
        return $this->last_error === null
            && $this->last_run_at?->gt(now()->subHours(self::EVERY_HOURS)) === true;
    }

    public function isActive(): bool
    {
        return $this->status !== self::IDLE
            && $this->updated_at?->gt(now()->subMinutes(self::STALE_MINUTES)) === true;
    }
}
