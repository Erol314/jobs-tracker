<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Assessment\AiPaused;
use App\Assessment\ClaudeCodeCli;
use App\Enums\AiAction;
use App\Enums\AssessmentStatus;
use App\Mcp\Prompts\WriteCoverLetters;
use App\Models\CoverLetter;
use App\Usage\AiTask;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Claude Code mode: runs Claude Code on this machine to write one waiting cover letter. */
class RunClaudeCodeCoverLetter implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = ClaudeCodeCli::TIMEOUT + 60;

    public function __construct(public int $coverLetterId, public ?string $model = null) {}

    public function handle(ClaudeCodeCli $cli): void
    {
        $waiting = fn () => CoverLetter::whereKey($this->coverLetterId)->where('status', AssessmentStatus::Waiting);
        if (! $waiting()->exists()) {
            return;
        }

        $job = CoverLetter::find($this->coverLetterId)?->jobPosting;
        try {
            $error = $cli->run(WriteCoverLetters::text([$this->coverLetterId]), AiTask::of(AiAction::CoverLetter, $job),
                $this->model);
        } catch (AiPaused) {
            return; // the letter stays marked; AiUse::resume() starts a new run for it
        }

        // Still waiting: the letter was not saved. Say why on the job page, so the owner can try again.
        $waiting()->update([
            'status' => AssessmentStatus::Failed,
            'run_requested_at' => null,
            'error' => $error ?? 'Claude Code finished without saving the letter.',
        ]);
    }

    public function failed(): void
    {
        CoverLetter::whereKey($this->coverLetterId)->where('status', AssessmentStatus::Waiting)->update([
            'status' => AssessmentStatus::Failed,
            'run_requested_at' => null,
            'error' => 'The Claude Code run stopped before it finished.',
        ]);
    }
}
