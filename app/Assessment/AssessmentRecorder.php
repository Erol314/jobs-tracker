<?php

namespace App\Assessment;

use App\Board\StageRules;
use App\Discovery\Countries;
use App\Enums\AssessmentStatus;
use App\Enums\Eligibility;
use App\Enums\SkipReason;
use App\Enums\Stage;
use App\Location\LocationCheck;
use App\Models\Company;
use App\Models\JobAssessment;
use App\Models\JobPosting;
use App\Models\Profile;

/**
 * Stores a finished assessment and applies it to the job: fills missing title/company/location, auto-skips a job
 * the owner cannot be hired for, remembers a company-wide hiring fact, and runs the stage rules for checks. Shared
 * by the API worker and Claude Code.
 */
class AssessmentRecorder
{
    /** @param array<string, mixed> $data an object matching AssessmentSchema */
    public function record(JobAssessment $assessment, array $data, ?string $model = null): void
    {
        // As it is now: the owner may have moved the job while Claude was reading it.
        $job = $assessment->jobPosting->refresh();
        $profile = Profile::current();
        [$eligibility, $data['eligibility_cap']] = self::eligibility($data, $job, $profile);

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
            ...($model ? ['model' => $model] : []),
        ]);

        $updates = array_filter([
            'title' => $job->title ? null : ($data['job_title'] ?? null),
            'location_text' => $job->location_text ? null : ($data['location_text'] ?? null),
            'company_id' => $job->company_id || blank($data['company_name'] ?? null) ? null : Company::findOrCreateByName($data['company_name'])->id,
        ]);
        $skip = self::skipReason($eligibility, $data['location']);
        if ($skip && $job->overridden_at === null && $job->stage !== Stage::Inbox) {
            StageRules::load()->takeBack($job, $skip); // a rule's move whose reason is gone
        }
        // Only from the Inbox: a job the owner already works on must not vanish because it was checked again.
        if ($skip && $job->overridden_at === null && $job->stage === Stage::Inbox) {
            $updates['skip_reason'] = $skip;
        } elseif (! $skip && $job->skip_reason?->fromCheck()) {
            $updates['skip_reason'] = null;
        }
        $job->update($updates);
        StageRules::load()->afterAssessment($job->fresh());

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

    /**
     * Claude's verdict, capped at "unclear" when the board limits the job to countries the owner can neither work
     * from nor relocate to (a target region let it through) and Claude only inferred "likely" from the posting. An
     * "eligible" verdict quotes the posting outright, so it stands.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: Eligibility, 1: string|null} the verdict and, when capped, why
     */
    public static function eligibility(array $data, ?JobPosting $job, Profile $profile): array
    {
        $verdict = Eligibility::tryFrom($data['eligibility']['verdict'] ?? '') ?? Eligibility::Unclear;
        $allowed = $job->allowed_countries ?? [];
        if ($verdict !== Eligibility::Likely || Countries::allows($allowed, $profile->workCountries()) !== false) {
            return [$verdict, null];
        }

        return [Eligibility::Unclear, 'The board limits this job to '.implode(', ', $allowed).'. Claude thought it '
            .'likely anyway, but only by inference: '.($data['eligibility']['reason'] ?? '')];
    }

    /**
     * Why a checked job leaves the Inbox, if it does. The app's own location rule names the exact problem, so it
     * wins over Claude's not_eligible.
     *
     * @param  array{skip: string|null}  $location  from LocationCheck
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
