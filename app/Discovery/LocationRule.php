<?php

declare(strict_types=1);

namespace App\Discovery;

use App\Assessment\AssessmentRecorder;
use App\Assessment\Assessments;
use App\Enums\AssessmentStatus;
use App\Enums\SkipReason;
use App\Enums\Stage;
use App\Location\LocationCheck;
use App\Models\JobPosting;
use App\Models\Profile;

/**
 * Re-applies the location rules to Inbox jobs after the owner's profile changes. Jobs the owner overrode or moved
 * past the Inbox are left alone.
 * - Not checked yet: a job limited to countries they take no remote work from (location table) is auto-skipped
 *   (and its waiting check dropped); one that fits again comes back and is checked.
 * - Checked: the place, timezone and priority rules (LocationCheck) run again on what Claude read.
 */
class LocationRule
{
    /** @return array{skipped: int, restored: int} */
    public function apply(): array
    {
        $profile = Profile::current();
        $result = ['skipped' => 0, 'restored' => 0];

        JobPosting::whereNotNull('allowed_countries')->whereNull('overridden_at')->where('stage', Stage::Inbox)
            ->whereDoesntHave('assessments', fn ($q) => $q->where('status', AssessmentStatus::Done))
            ->each(function (JobPosting $job) use ($profile, &$result) {
                $fits = $profile->takesRemoteFrom($job->allowed_countries ?? []) !== false;

                if (! $fits && $job->skip_reason === null) {
                    $job->update(['skip_reason' => SkipReason::Location]);
                    $job->assessments()->where('status', AssessmentStatus::Waiting)->delete();
                    $result['skipped']++;
                } elseif ($fits && $job->skip_reason === SkipReason::Location) {
                    $job->update(['skip_reason' => null]);
                    if (! $job->assessments()->exists()) {
                        Assessments::queue($job, canWait: true);
                    }
                    $result['restored']++;
                }
            });

        JobPosting::with('latestVerdict')->whereNull('overridden_at')->where('stage', Stage::Inbox)
            ->whereHas('assessments', fn ($q) => $q->where('status', AssessmentStatus::Done))
            ->each(function (JobPosting $job) use ($profile, &$result) {
                $a = $job->latestVerdict;
                $verdict = $a?->verdict();
                if ($a === null || $a->status !== AssessmentStatus::Done || $verdict === null) {
                    return;
                }
                $location = LocationCheck::evaluate($profile, $verdict, $a->fit_score ?? 0, $job);
                // Only the location part, and the verdict it may replace, change: the rest stays as it was stored.
                $eligibility = $location->eligibility ?? $verdict->eligibility();
                $a->update(['eligibility' => $eligibility,
                    'data' => [...$a->data ?? [], 'location' => $location->toArray()]]);

                $skip = AssessmentRecorder::skipReason($eligibility, $location);
                if ($skip !== null && $job->skip_reason === null) {
                    $job->update(['skip_reason' => $skip]);
                    $result['skipped']++;
                } elseif ($skip !== null && $job->skip_reason->fromCheck()) {
                    $job->update(['skip_reason' => $skip]);
                } elseif ($skip === null && $job->skip_reason?->fromCheck() === true) {
                    $job->update(['skip_reason' => null]);
                    $result['restored']++;
                }
            });

        return $result;
    }
}
