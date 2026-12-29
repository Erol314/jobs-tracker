<?php

declare(strict_types=1);

namespace App\Models;

use App\Assessment\AiUse;
use App\Enums\AssessmentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A cover letter Claude wrote for one job. `generated_text` is Claude's draft, `text` the owner's edited copy.
 *
 * @property array{
 *     language?: string|null,
 *     claims?: list<array{sentence: string, cv_evidence: string}>,
 *     gaps?: list<string>,
 *     posting_asks?: list<string>,
 * }|null $data
 * @property-read JobPosting $jobPosting never null: job_posting_id is NOT NULL and deleting the job deletes this row
 */
class CoverLetter extends Model
{
    #[\Override]
    protected $guarded = ['id'];

    public const LENGTHS = ['short', 'medium'];

    #[\Override]
    protected function casts(): array
    {
        return [
            'status' => AssessmentStatus::class,
            'data' => 'array',
            'run_requested_at' => 'datetime',
        ];
    }

    /**
     * A Claude Code run was asked for this letter and may still be going (runs time out well within this window).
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

    /** @return BelongsTo<CvVersion, $this> */
    public function cvVersion(): BelongsTo
    {
        return $this->belongsTo(CvVersion::class);
    }

    /** @return array<string, mixed> what the job page shows */
    public function toPage(): array
    {
        return [
            ...$this->only(['id', 'model', 'notes', 'language', 'length', 'text', 'generated_text', 'error']),
            'created_at' => $this->created_at,
            'status' => $this->status->value,
            'running' => $this->isRunning(),
            'data' => $this->data,
            'cv_version' => $this->cvVersion?->only(['id', 'number', 'label']),
        ];
    }
}
