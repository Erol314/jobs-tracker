<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Ai\AnswerStatus;
use App\Ai\LlmException;
use App\Ai\LlmGateway;
use App\Assessment\AiPaused;
use App\Assessment\ClaudeError;
use App\CoverLetter\CoverLetterPrompt;
use App\CoverLetter\CoverLetters;
use App\Enums\AiAction;
use App\Enums\AssessmentStatus;
use App\Models\AppSetting;
use App\Models\CoverLetter;
use App\Models\Profile;
use App\Usage\AiTask;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** API mode: asks Claude for one cover letter. In Claude Code mode the MCP tools do this. */
class WriteCoverLetter implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Guzzle timeout 120 s x (2 SDK retries + 1). Keep DB_QUEUE_RETRY_AFTER above this. */
    public int $timeout = 420;

    public function __construct(public int $coverLetterId) {}

    public function handle(LlmGateway $gateway): void
    {
        $letter = CoverLetter::with('jobPosting.company')->find($this->coverLetterId);
        $settings = AppSetting::current();
        if ($letter === null || $letter->status !== AssessmentStatus::Queued) {
            return;
        }
        if (blank($settings->claude_api_key)) {
            $this->markFailed($letter, 'Add your Claude API key in Settings → Claude.');

            return;
        }

        try {
            $system = CoverLetterPrompt::system(Profile::current());
            $answer = $gateway->structured($letter->model, 'medium', $system, CoverLetterPrompt::user($letter),
                CoverLetterPrompt::schema(), AiTask::of(AiAction::CoverLetter, $letter->jobPosting));
        } catch (AiPaused) {
            return; // stays as it is; AiUse::resume() sends it again
        } catch (LlmException $e) {
            $this->markFailed($letter, $e->getMessage());

            return;
        }

        $refused = $answer->status === AnswerStatus::Refused;
        if ($refused || $answer->data === null || blank($answer->data['letter'] ?? null)) {
            $this->markFailed($letter, $refused
                ? 'Claude declined to write this letter.' : 'Claude returned no letter.');

            return;
        }

        CoverLetters::save($letter, $answer->data);
    }

    public function failed(?Throwable $e): void
    {
        $letter = CoverLetter::find($this->coverLetterId);
        if ($letter !== null && $letter->status === AssessmentStatus::Queued) {
            $this->markFailed($letter, 'Writing stopped unexpectedly: '.ClaudeError::explain($e));
        }
    }

    private function markFailed(CoverLetter $letter, string $message): void
    {
        $letter->update(['status' => AssessmentStatus::Failed, 'error' => $message]);
    }
}
