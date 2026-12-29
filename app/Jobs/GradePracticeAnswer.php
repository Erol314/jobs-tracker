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
use App\Models\PracticeAttempt;
use App\Models\Profile;
use App\Practice\GradePrompt;
use App\Practice\Grading;
use App\Usage\AiTask;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** API mode: asks Claude to grade one practice answer. In Claude Code mode the MCP tools do this. */
class GradePracticeAnswer implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Guzzle timeout 120 s x (2 SDK retries + 1). Keep DB_QUEUE_RETRY_AFTER above this. */
    public int $timeout = 420;

    public function __construct(public int $practiceAttemptId) {}

    public function handle(ClaudeGateway $gateway): void
    {
        $attempt = PracticeAttempt::with('practiceItem', 'jobPosting')->find($this->practiceAttemptId);
        $settings = AppSetting::current();
        if ($attempt === null || $attempt->status !== AssessmentStatus::Queued) {
            return;
        }
        if (blank($settings->claude_api_key)) {
            $this->markFailed($attempt, 'Add your Claude API key in Settings → Claude.');

            return;
        }

        try {
            $result = $gateway->structured($settings->claude_api_key, $attempt->model, 'low',
                GradePrompt::system(Profile::current()), GradePrompt::user($attempt), GradePrompt::schema(),
                AiTask::of(AiAction::PracticeGrade, $attempt->jobPosting));
        } catch (AiPaused) {
            return; // stays as it is; AiUse::resume() sends it again
        } catch (AnthropicException $e) {
            $this->markFailed($attempt, ClaudeError::explain($e));

            return;
        }

        if ($result['stop_reason'] === 'refusal' || ! Grading::save($attempt, $result['data'] ?? [])) {
            $this->markFailed($attempt, $result['stop_reason'] === 'refusal'
                ? 'Claude declined to grade this answer.' : 'Claude returned no grade.');
        }
    }

    public function failed(?Throwable $e): void
    {
        $attempt = PracticeAttempt::find($this->practiceAttemptId);
        if ($attempt !== null && $attempt->status === AssessmentStatus::Queued) {
            $this->markFailed($attempt, 'Grading stopped unexpectedly: '.ClaudeError::explain($e));
        }
    }

    private function markFailed(PracticeAttempt $attempt, string $message): void
    {
        $attempt->update(['status' => AssessmentStatus::Failed, 'error' => $message]);
    }
}
