<?php

namespace App\Assessment;

use App\Enums\AssessmentStatus;
use App\Enums\Eligibility;
use App\Enums\SkipReason;
use App\Models\Company;
use App\Models\JobAssessment;
use App\Models\Profile;

/**
 * Stores a finished assessment and applies it to the job: fills missing title/company/location, auto-skips a job
 * the owner cannot be hired for, and remembers a company-wide hiring fact. Shared by the API worker and Claude Code.
 */
class AssessmentRecorder
{
    /** @param array<string, mixed> $data an object matching AssessmentSchema */
    public function record(JobAssessment $assessment, array $data, ?string $model = null): void
    {
        $job = $assessment->jobPosting;
        $profile = Profile::current();
        $eligibility = Eligibility::tryFrom($data['eligibility']['verdict'] ?? '') ?? Eligibility::Unclear;

        $data['requirements'] = FitScore::requirements($data['requirements'] ?? null);
        $data['fit'] = FitScore::compute($data);

        $assessment->update([
            'status' => AssessmentStatus::Done,
            'error' => null,
            'eligibility' => $eligibility,
            'fit_score' => $data['fit']['score'],
            'data' => $data,
            ...($model ? ['model' => $model] : []),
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

    /** Claude declined or returned nothing: keep the job visible as "unclear" instead of failing it. */
    public function recordNoVerdict(JobAssessment $assessment, string $reason): void
    {
        $assessment->update([
            'status' => AssessmentStatus::Done,
            'eligibility' => Eligibility::Unclear,
            'data' => ['eligibility' => ['verdict' => 'unclear', 'reason' => $reason, 'quote' => null]],
        ]);
    }
}
