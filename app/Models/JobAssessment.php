<?php

namespace App\Models;

use App\Enums\AssessmentStatus;
use App\Enums\Eligibility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, mixed>|null $data the assessment as AssessmentSchema describes it
 * @property-read JobPosting $jobPosting never null: job_posting_id is NOT NULL and deleting the job deletes this row
 */
class JobAssessment extends Model
{
    protected $guarded = ['id'];

    #[\Override]
    protected function casts(): array
    {
        return [
            'status' => AssessmentStatus::class,
            'eligibility' => Eligibility::class,
            'data' => 'array',
            'called_at' => 'datetime',
            'run_requested_at' => 'datetime',
        ];
    }

    /** A Claude Code run was asked for this check and may still be going (runs time out well within this window). */
    public function isRunning(): bool
    {
        return $this->status === AssessmentStatus::Waiting
            && $this->run_requested_at !== null
            && $this->run_requested_at->gt(now()->subMinutes(30));
    }

    /** @return BelongsTo<JobPosting, $this> */
    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }
}
