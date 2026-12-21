<?php

namespace App\Jobs;

use Anthropic\Core\Exceptions\AnthropicException;
use App\Assessment\AssessmentSchema;
use App\Assessment\ClaudeGateway;
use App\Assessment\PromptBuilder;
use App\Enums\AssessmentStatus;
use App\Enums\Eligibility;
use App\Enums\SkipReason;
use App\Models\AppSetting;
use App\Models\Company;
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

    public function handle(ClaudeGateway $gateway): void
    {
        $assessment = JobAssessment::with('jobPosting.company')->find($this->assessmentId);
        if (! $assessment) {
            return;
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
            $assessment->update(['error' => 'Waiting: daily limit reached']);
            $this->release((int) now()->diffInSeconds(today()->addDay()->addMinutes(5)));

            return;
        }

        $job = $assessment->jobPosting;
        $facts = $job->company?->hiringFacts()->where('country', $profile->residence_country)->latest('learned_at')->get() ?? collect();
        $prompts = new PromptBuilder;
        $effort = $assessment->model === $settings->default_model ? 'low' : 'medium';

        $assessment->update(['called_at' => now(), 'error' => null]);
        try {
            $result = $gateway->structured(
                $settings->claude_api_key, $assessment->model, $effort,
                $prompts->system($profile), $prompts->user($job, $facts), AssessmentSchema::schema(),
            );
        } catch (AnthropicException $e) {
            $this->markFailed($assessment, $e->getMessage());

            return;
        }

        if ($result['stop_reason'] === 'refusal' || ! is_array($result['data'])) {
            $reason = $result['stop_reason'] === 'refusal' ? 'Claude declined to assess this posting' : 'Claude returned no assessment';
            $assessment->update([
                'status' => AssessmentStatus::Done,
                'eligibility' => Eligibility::Unclear,
                'data' => ['eligibility' => ['verdict' => 'unclear', 'reason' => $reason, 'quote' => null]],
            ]);

            return;
        }

        $data = $result['data'];
        $eligibility = Eligibility::tryFrom($data['eligibility']['verdict'] ?? '') ?? Eligibility::Unclear;
        $assessment->update([
            'status' => AssessmentStatus::Done,
            'eligibility' => $eligibility,
            'fit_score' => max(0, min(100, (int) ($data['fit_score'] ?? 0))),
            'data' => $data,
        ]);

        $updates = array_filter([
            'title' => $job->title ? null : ($data['job_title'] ?? null),
            'location_text' => $job->location_text ? null : ($data['location_text'] ?? null),
            'company_id' => $job->company_id || blank($data['company_name'] ?? null) ? null : Company::findOrCreateByName($data['company_name'])->id,
        ]);
        if ($eligibility === Eligibility::NotEligible && $job->overridden_at === null) {
            $updates['skip_reason'] = SkipReason::NotEligible;
        } elseif ($job->skip_reason === SkipReason::NotEligible && $eligibility !== Eligibility::NotEligible) {
            $updates['skip_reason'] = null;
        }
        $job->update($updates);

        $fact = $data['company_fact'] ?? null;
        if (is_array($fact) && $job->fresh()->company_id) {
            $job->company()->first()->hiringFacts()->create([
                'country' => $profile->residence_country,
                'can_hire' => (bool) $fact['can_hire'],
                'routes' => $fact['routes'] ?? [],
                'evidence' => $fact['evidence'] ?? null,
                'job_posting_id' => $job->id,
                'source' => 'claude',
                'learned_at' => now(),
            ]);
        }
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
