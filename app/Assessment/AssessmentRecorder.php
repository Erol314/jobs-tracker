<?php

namespace App\Assessment;

use App\Board\StageRules;
use App\Enums\AssessmentStatus;
use App\Enums\Eligibility;
use App\Enums\SkipReason;
use App\Enums\Stage;
use App\Location\LocationCheck;
use App\Models\Company;
use App\Models\JobAssessment;
use App\Models\Profile;

/**
 * Stores a finished assessment and applies it to the job: fills missing title/company/location, auto-skips a job
 * the owner cannot be hired for, remembers a company-wide hiring fact, and runs the stage rules for checks. Shared
 * by the API worker and Claude Code.
 */
class AssessmentRecorder
{
    /** @param array<mixed> $data Claude's answer, as sent: an object meant to match AssessmentSchema */
    public function record(JobAssessment $assessment, array $data, ?string $model = null): void
    {
        // As it is now: the owner may have moved the job while Claude was reading it.
        $job = $assessment->jobPosting->refresh();
        $profile = Profile::current();
        $verdict = data_get($data, 'eligibility.verdict');
        $eligibility = (is_string($verdict) ? Eligibility::tryFrom($verdict) : null) ?? Eligibility::Unclear;

        $data['requirements'] = FitScore::requirements($data['requirements'] ?? null);
        $data['fit'] = FitScore::compute($data);
        $data['location'] = LocationCheck::evaluate($profile, $data, $job);

        $assessment->update([
            'status' => AssessmentStatus::Done,
            'error' => null,
            'eligibility' => $eligibility,
            'fit_score' => $data['fit']['score'],
            'data' => $data,
            'profile_hash' => $assessment->profile_hash ?? $profile->verdictHash(),
            ...(filled($model) ? ['model' => $model] : []),
        ]);

        $company = $data['company_name'] ?? null;
        $updates = array_filter([
            'title' => filled($job->title) ? null : ($data['job_title'] ?? null),
            'location_text' => filled($job->location_text) ? null : ($data['location_text'] ?? null),
            'company_id' => $job->company_id !== null || ! is_string($company) || blank($company)
                ? null : Company::findOrCreateByName($company)->id,
        ], filled(...));
        $skip = self::skipReason($eligibility, $data['location']);
        if ($skip !== null && $job->overridden_at === null && $job->stage !== Stage::Inbox) {
            StageRules::load()->takeBack($job, $skip); // a rule's move whose reason is gone
        }
        // Only from the Inbox: a job the owner already works on must not vanish because it was checked again.
        if ($skip !== null && $job->overridden_at === null && $job->stage === Stage::Inbox) {
            $updates['skip_reason'] = $skip;
        } elseif ($skip === null && $job->skip_reason?->fromCheck() === true) {
            $updates['skip_reason'] = null;
        }
        $job->update($updates);
        StageRules::load()->afterAssessment($job->refresh());

        $fact = $data['company_fact'] ?? null;
        $company = $job->company;
        if (is_array($fact) && $company !== null) {
            $company->hiringFacts()->create([
                'country' => $profile->residence_country,
                'can_hire' => (bool) ($fact['can_hire'] ?? false),
                'routes' => $fact['routes'] ?? [],
                'evidence' => $fact['evidence'] ?? null,
                'job_posting_id' => $job->id,
                'source' => 'claude',
                'learned_at' => now(),
            ]);
        }
    }

    /**
     * Why a checked job leaves the Inbox, if it does. The app's own location rule names the exact problem, so it
     * wins over Claude's not_eligible.
     *
     * @param  array{skip: string|null, ...}  $location  from LocationCheck
     */
    public static function skipReason(?Eligibility $eligibility, array $location): ?SkipReason
    {
        return SkipReason::tryFrom((string) $location['skip'])
            ?? ($eligibility === Eligibility::NotEligible ? SkipReason::NotEligible : null);
    }

    /** Claude declined or returned nothing: keep the job visible as "unclear" instead of failing it. */
    public function recordNoVerdict(JobAssessment $assessment, string $reason): void
    {
        $assessment->update([
            'status' => AssessmentStatus::Done,
            'eligibility' => Eligibility::Unclear,
            'data' => ['eligibility' => ['verdict' => 'unclear', 'reason' => $reason, 'quote' => null]],
            'profile_hash' => $assessment->profile_hash ?? Profile::current()->verdictHash(),
        ]);
    }
}
