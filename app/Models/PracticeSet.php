<?php

declare(strict_types=1);

namespace App\Models;

use App\Assessment\AiUse;
use App\Enums\AssessmentStatus;
use App\Enums\Step;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One request for interview practice questions for a job. Claude writes them in the background; they land as
 * practice items. `step` is the interview round the job was at, which sets the mix of questions.
 *
 * @property-read JobPosting $jobPosting never null: job_posting_id is NOT NULL and deleting the job deletes this row
 */
class PracticeSet extends Model
{
    #[\Override]
    protected $guarded = ['id'];

    #[\Override]
    protected function casts(): array
    {
        return [
            'status' => AssessmentStatus::class,
            'step' => Step::class,
            'run_requested_at' => 'datetime',
        ];
    }

    /**
     * A Claude Code run was asked for this set and may still be going (runs time out well within this window).
     *
     * @param  bool|null  $paused  whether AI use is paused, for a caller that asks about many
     */
    public function isRunning(?bool $paused = null): bool
    {
        return $this->status === AssessmentStatus::Waiting
            && $this->run_requested_at !== null
            && $this->run_requested_at->gt(now()->subMinutes(30))
            && ! ($paused ?? AiUse::paused()); // held for the resume, not under way
    }

    /** @return BelongsTo<JobPosting, $this> */
    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }

    /** @return HasMany<PracticeItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PracticeItem::class);
    }
}
