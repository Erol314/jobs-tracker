<?php

declare(strict_types=1);

namespace App\Jobs;

use Anthropic\Core\Exceptions\AnthropicException;
use App\Assessment\AiPaused;
use App\Assessment\ClaudeError;
use App\Assessment\ClaudeGateway;
use App\Enums\AiAction;
use App\Enums\AssessmentStatus;
use App\Models\AppSetting;
use App\Models\PracticeSet;
use App\Models\Profile;
use App\Practice\QuestionPrompt;
use App\Practice\Questions;
use App\Usage\AiTask;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** API mode: asks Claude for one set of interview practice questions. In Claude Code mode the MCP tools do this. */
class MakePracticeQuestions implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Guzzle timeout 120 s x (2 SDK retries + 1). Keep DB_QUEUE_RETRY_AFTER above this. */
    public int $timeout = 420;

    public function __construct(public int $practiceSetId) {}

    public function handle(ClaudeGateway $gateway): void
    {
        $set = PracticeSet::with('jobPosting.company')->find($this->practiceSetId);
        $settings = AppSetting::current();
        if ($set === null || $set->status !== AssessmentStatus::Queued) {
            return;
        }
        if (blank($settings->claude_api_key)) {
            $this->markFailed($set, 'Add your Claude API key in Settings → Claude.');

            return;
        }

        try {
            $result = $gateway->structured($settings->claude_api_key, $set->model, 'medium',
                QuestionPrompt::system(Profile::current()), QuestionPrompt::user($set), QuestionPrompt::schema(),
                AiTask::of(AiAction::PracticeQuestions, $set->jobPosting));
        } catch (AiPaused) {
            return; // stays as it is; AiUse::resume() sends it again
        } catch (AnthropicException $e) {
            $this->markFailed($set, ClaudeError::explain($e));

            return;
        }

        if ($result['stop_reason'] === 'refusal') {
            $this->markFailed($set, 'Claude declined to write these questions.');

            return;
        }

        if (Questions::save($set, $result['data'] ?? []) === 0) {
            $this->markFailed($set, 'Claude returned no new questions.');
        }
    }

    public function failed(?Throwable $e): void
    {
        $set = PracticeSet::find($this->practiceSetId);
        if ($set !== null && $set->status === AssessmentStatus::Queued) {
            $this->markFailed($set, 'Writing stopped unexpectedly: '.ClaudeError::explain($e));
        }
    }

    private function markFailed(PracticeSet $set, string $message): void
    {
        $set->update(['status' => AssessmentStatus::Failed, 'error' => $message]);
    }
}
