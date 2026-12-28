<?php

namespace App\Jobs;

use App\Ai\LlmException;
use App\Ai\LlmGateway;
use App\Assessment\AssessmentRecorder;
use App\Assessment\AssessmentSchema;
use App\Assessment\PromptBuilder;
use App\Enums\AssessmentStatus;
use App\Models\AppSetting;
use App\Models\JobAssessment;
use App\Models\Profile;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class AssessJobPosting implements ShouldQueue
{
    use Queueable;

    /** Unlimited attempts so a job held back by the daily limit can be released and run later. */
    public int $tries = 0;

    /** ...but a crash is final: failed() records it, the user retries from the job page. */
    public int $maxExceptions = 1;

    /** Guzzle timeout 120 s x (2 SDK retries + 1). Keep DB_QUEUE_RETRY_AFTER above this. */
    public int $timeout = 420;

    public function __construct(public int $assessmentId) {}

    public function handle(LlmGateway $gateway): void
    {
        $assessment = JobAssessment::with('jobPosting.company')->find($this->assessmentId);
        if (! $assessment) {
            return;
        }
        $settings = AppSetting::current();
        $profile = Profile::current();

        if (! ($settings->activeProvider?->isConfigured() ?? false)) {
            $this->markFailed($assessment, 'Configure an AI provider in Settings → AI.');

            return;
        }
        if (! $profile->isComplete()) {
            $this->markFailed($assessment, 'Complete your job profile (country of residence and CV) first.');

            return;
        }
        if (JobAssessment::whereDate('called_at', today())->count() >= $settings->max_assessments_per_day) {
            $assessment->update(['error' => 'Waiting: daily limit reached']);
            $this->release((int) now()->diffInSeconds(today()->addDay()->addMinutes(5)));

            return;
        }

        $job = $assessment->jobPosting;
        $facts = $job->company?->hiringFacts()
            ->where('country', $profile->residence_country)
            ->latest('learned_at')
            ->get() ?? collect();
        $prompts = new PromptBuilder;
        $defaultModel = $settings->effectiveDefaultModel();
        $effort = $assessment->model === $defaultModel ? 'low' : 'medium';

        $assessment->update([
            'provider_id' => $assessment->provider_id ?? $settings->active_provider_id,
            'called_at' => now(),
            'error' => null,
        ]);
        try {
            $result = $gateway->structured(
                $assessment->model,
                $effort,
                $prompts->system($profile),
                $prompts->user($job, $facts),
                AssessmentSchema::schema(),
            );
        } catch (LlmException $e) {
            $this->markFailed($assessment, $e->getMessage());

            return;
        }

        $recorder = app(AssessmentRecorder::class);
        if ($result['status'] === 'refused' || $result['status'] === 'empty' || ! is_array($result['data'])) {
            $reason = $result['status'] === 'refused'
                ? 'AI declined to assess this posting'
                : 'AI returned no assessment';
            $recorder->recordNoVerdict($assessment, $reason);

            return;
        }

        $recorder->record($assessment, $result['data']);
    }

    public function failed(?Throwable $e): void
    {
        $assessment = JobAssessment::find($this->assessmentId);
        if ($assessment && $assessment->status === AssessmentStatus::Queued) {
            $this->markFailed($assessment, 'The check stopped unexpectedly: '.($e?->getMessage() ?: 'unknown error'));
        }
    }

    private function markFailed(JobAssessment $assessment, string $message): void
    {
        $assessment->update(['status' => AssessmentStatus::Failed, 'error' => $message]);
    }
}
