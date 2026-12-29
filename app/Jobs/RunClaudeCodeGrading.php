<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Assessment\AiPaused;
use App\Assessment\ClaudeCodeCli;
use App\Enums\AiAction;
use App\Enums\AssessmentStatus;
use App\Mcp\Prompts\GradePracticeAnswers;
use App\Models\PracticeAttempt;
use App\Usage\AiTask;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Claude Code mode: runs Claude Code on this machine to grade a job's waiting practice answers in one go. */
class RunClaudeCodeGrading implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = ClaudeCodeCli::TIMEOUT + 60;

    /** @param  list<int>  $practiceAttemptIds */
    public function __construct(public array $practiceAttemptIds, public ?string $model = null) {}

    public function handle(ClaudeCodeCli $cli): void
    {
        $waiting = fn () => PracticeAttempt::whereKey($this->practiceAttemptIds)
            ->where('status', AssessmentStatus::Waiting);
        if (! $waiting()->exists()) {
            return;
        }

        $job = PracticeAttempt::whereKey($this->practiceAttemptIds)->first()?->jobPosting;
        try {
            $error = $cli->run(GradePracticeAnswers::text($this->practiceAttemptIds),
                AiTask::of(AiAction::PracticeGrade, $job), $this->model);
        } catch (AiPaused) {
            return; // the answers stay marked; AiUse::resume() starts a new run for them
        }

        // Still waiting: those answers were not graded. Say why on the job page, so the owner can try again.
        $waiting()->update([
            'status' => AssessmentStatus::Failed,
            'run_requested_at' => null,
            'error' => $error ?? 'Claude Code finished without grading this answer.',
        ]);
    }

    public function failed(): void
    {
        PracticeAttempt::whereKey($this->practiceAttemptIds)->where('status', AssessmentStatus::Waiting)->update([
            'status' => AssessmentStatus::Failed,
            'run_requested_at' => null,
            'error' => 'The Claude Code run stopped before it finished.',
        ]);
    }
}
