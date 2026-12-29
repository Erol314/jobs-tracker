<?php

declare(strict_types=1);

namespace App\Jobs;

use Anthropic\Core\Exceptions\AnthropicException;
use App\Assessment\AiPaused;
use App\Assessment\AiUse;
use App\Assessment\AssessmentRecorder;
use App\Assessment\AssessmentSchema;
use App\Assessment\ClaudeError;
use App\Assessment\ClaudeGateway;
use App\Assessment\PromptBuilder;
use App\Assessment\Verdict\Verdict;
use App\Enums\AssessmentStatus;
use App\Models\AppSetting;
use App\Models\JobAssessment;
use App\Models\Profile;
use App\Usage\AiTask;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class AssessJobPosting implements ShouldQueue
{
    use Queueable;

    public const DAILY_LIMIT = 'Waiting: daily limit reached';

    /** Unlimited attempts so a job held back by the daily limit can be released and run later. */
    public int $tries = 0;

    /** ...but a crash is final: failed() records it, the user retries from the job page. */
    public int $maxExceptions = 1;

    /** Guzzle timeout 120 s x (2 SDK retries + 1). Keep DB_QUEUE_RETRY_AFTER above this. */
    public int $timeout = 420;

    public function __construct(public int $assessmentId) {}

    public function handle(ClaudeGateway $gateway): void
    {
        $assessment = JobAssessment::with('jobPosting.company')->find($this->assessmentId);
        // Already done by an earlier copy of this job (resuming queues held checks again): never pay twice.
        if ($assessment === null || $assessment->status !== AssessmentStatus::Queued) {
            return;
        }
        if (AiUse::paused()) {
            return; // stays as it is; AiUse::resume() sends it again
        }
        $settings = AppSetting::current();
        $profile = Profile::current();

        if (blank($settings->claude_api_key)) {
            $this->markFailed($assessment, 'Add your Claude API key in Settings → Claude.');

            return;
        }
        if (! $profile->isComplete()) {
            $this->markFailed($assessment, 'Complete your job profile (country of residence and CV) first.');

            return;
        }
        if (JobAssessment::whereDate('called_at', today())->count() >= $settings->max_assessments_per_day) {
            $assessment->update(['error' => self::DAILY_LIMIT]);
            // SQLite may refuse it for a moment while the app writes something else.
            retry(5, fn () => $this->release((int) now()->diffInSeconds(today()->addDay()->addMinutes(5))), 100);

            return;
        }

        $job = $assessment->jobPosting;
        $facts = $job->company?->hiringFacts()->where('country', $profile->residence_country)->latest('learned_at')->get() ?? collect();
        $prompts = new PromptBuilder;
        $effort = $assessment->model === $settings->default_model ? 'low' : 'medium';

        $assessment->update(['called_at' => now(), 'error' => null, 'profile_hash' => $profile->verdictHash()]);
        try {
            $result = $gateway->structured(
                $settings->claude_api_key, $assessment->model, $effort,
                $prompts->system($profile), $prompts->user($job, $facts), AssessmentSchema::schema(),
                AiTask::check($assessment),
            );
        } catch (AiPaused) {
            $assessment->update(['called_at' => null]); // paused just before the call: not counted for today

            return;
        } catch (AnthropicException $e) {
            $this->markFailed($assessment, ClaudeError::explain($e));

            return;
        }

        $recorder = app(AssessmentRecorder::class);
        if ($result['stop_reason'] === 'refusal' || ! is_array($result['data'])) {
            $recorder->recordNoVerdict($assessment, $result['stop_reason'] === 'refusal' ? 'Claude declined to assess this posting' : 'Claude returned no assessment');

            return;
        }

        $verdict = Verdict::fromAnswer($result['data'], "Claude: assessment {$assessment->id}");
        $recorder->record($assessment, $verdict);
    }

    public function failed(?Throwable $e): void
    {
        $assessment = JobAssessment::find($this->assessmentId);
        if ($assessment !== null && $assessment->status === AssessmentStatus::Queued) {
            $this->markFailed($assessment, 'The check stopped unexpectedly: '.ClaudeError::explain($e));
        }
    }

    private function markFailed(JobAssessment $assessment, string $message): void
    {
        $assessment->update(['status' => AssessmentStatus::Failed, 'error' => $message]);
    }
}
