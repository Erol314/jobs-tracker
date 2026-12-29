<?php

declare(strict_types=1);

namespace App\Models;

use App\Assessment\AiUse;
use App\Enums\AssessmentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One answer to a practice question and its grade: 1-4 against the question's points, the points covered with the
 * words of the answer that show them, the points missed, one next step and the answer rewritten from the job
 * seeker's own facts. When the owner disagrees, `dispute` holds their note and `first_grade` the grade before it.
 *
 * @property array{
 *     covered: list<array{point: string, quote: string}>,
 *     missed: list<string>,
 *     next_step: string,
 *     rewrite: string,
 * }|null $feedback
 * @property array{score: int, feedback: array<string, mixed>|null}|null $first_grade
 * @property-read PracticeItem $practiceItem never null: deleting the question deletes its answers
 */
class PracticeAttempt extends Model
{
    #[\Override]
    protected $guarded = ['id'];

    #[\Override]
    protected function casts(): array
    {
        return [
            'status' => AssessmentStatus::class,
            'feedback' => 'array',
            'first_grade' => 'array',
            'run_requested_at' => 'datetime',
        ];
    }

    /**
     * A Claude Code run was asked to grade this answer and may still be going (runs time out well within this window).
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

    /** @return BelongsTo<PracticeItem, $this> */
    public function practiceItem(): BelongsTo
    {
        return $this->belongsTo(PracticeItem::class);
    }

    /** @return BelongsTo<JobPosting, $this> */
    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }

    /** @return array<string, mixed> what the job page shows */
    public function toPage(bool $paused): array
    {
        return [
            ...$this->only(['id', 'answer', 'model', 'score', 'feedback', 'error', 'dispute', 'created_at']),
            'first_score' => $this->first_grade['score'] ?? null,
            'status' => $this->status->value,
            'running' => $this->isRunning($paused),
        ];
    }
}
