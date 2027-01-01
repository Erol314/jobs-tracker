<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Assessment\Verdict\Verdict;
use App\Board\StageRules;
use App\Enums\AssessmentStatus;
use App\Enums\Eligibility;
use App\Enums\SkipReason;
use App\Enums\Stage;
use App\Location\LocationCheck;
use App\Location\LocationResult;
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
    public function record(JobAssessment $assessment, Verdict $verdict, ?string $model = null): void
    {
        // As it is now: the owner may have moved the job while Claude was reading it.
        $job = $assessment->jobPosting->refresh();
        $profile = Profile::current();
        $fit = FitScore::compute($verdict);
        $location = LocationCheck::evaluate($profile, $verdict, $fit->score, $job);
        // The app's own verdict wins where it has one ("ask them"); Claude's stays in data.eligibility.
        $eligibility = $location->eligibility ?? $verdict->eligibility();

        $assessment->update([
            'status' => AssessmentStatus::Done,
            'error' => null,
            'eligibility' => $eligibility,
            'fit_score' => $fit->score,
            'data' => [...$verdict->toArray(), 'fit' => $fit->toArray(), 'location' => $location->toArray()],
            'profile_hash' => $assessment->profile_hash ?? $profile->verdictHash(),
            ...(filled($model) ? ['model' => $model] : []),
        ]);

        $company = $verdict->companyName;
        $updates = array_filter([
            'title' => filled($job->title) ? null : $verdict->jobTitle,
            'location_text' => filled($job->location_text) ? null : $verdict->locationText,
            'company_id' => $job->company_id !== null || blank($company)
                ? null : Company::findOrCreateByName($company)->id,
        ], filled(...));
        $skip = self::skipReason($eligibility, $location);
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

        $fact = $verdict->companyFact;
        $company = $job->company;
        if ($fact !== null && $company !== null) {
            $company->hiringFacts()->create([
                'country' => $profile->residence_country,
                'can_hire' => $fact->canHire,
                'routes' => $fact->routes,
                'evidence' => $fact->evidence,
                'job_posting_id' => $job->id,
                'source' => 'claude',
                'learned_at' => now(),
            ]);
        }
    }

    /**
     * Why a checked job leaves the Inbox, if it does. The app's own location rule names the exact problem, so it
     * wins over Claude's not_eligible.
     */
    public static function skipReason(?Eligibility $eligibility, LocationResult $location): ?SkipReason
    {
        return $location->skip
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
