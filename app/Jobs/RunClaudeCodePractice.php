<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Assessment\AiPaused;
use App\Assessment\ClaudeCodeCli;
use App\Enums\AiAction;
use App\Enums\AssessmentStatus;
use App\Mcp\Prompts\WritePracticeQuestions;
use App\Models\PracticeSet;
use App\Usage\AiTask;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Claude Code mode: runs Claude Code on this machine to write one waiting set of practice questions. */
class RunClaudeCodePractice implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = ClaudeCodeCli::TIMEOUT + 60;

    public function __construct(public int $practiceSetId, public ?string $model = null) {}

    public function handle(ClaudeCodeCli $cli): void
    {
        $waiting = fn () => PracticeSet::whereKey($this->practiceSetId)->where('status', AssessmentStatus::Waiting);
        if (! $waiting()->exists()) {
            return;
        }

        $job = PracticeSet::find($this->practiceSetId)?->jobPosting;
        try {
            $error = $cli->run(WritePracticeQuestions::text([$this->practiceSetId]),
                AiTask::of(AiAction::PracticeQuestions, $job), $this->model);
        } catch (AiPaused) {
            return; // the set stays marked; AiUse::resume() starts a new run for it
        }

        // Still waiting: no questions were saved. Say why on the job page, so the owner can try again.
        $waiting()->update([
            'status' => AssessmentStatus::Failed,
            'run_requested_at' => null,
            'error' => $error ?? 'Claude Code finished without saving the questions.',
        ]);
    }

    public function failed(): void
    {
        PracticeSet::whereKey($this->practiceSetId)->where('status', AssessmentStatus::Waiting)->update([
            'status' => AssessmentStatus::Failed,
            'run_requested_at' => null,
            'error' => 'The Claude Code run stopped before it finished.',
        ]);
    }
}
