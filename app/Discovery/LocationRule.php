<?php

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
 * - Not checked yet: a job limited to countries they can neither work from nor target is auto-skipped (and its
 *   waiting check dropped); one that fits again comes back and is checked.
 * - Checked: the place, timezone and priority rules (LocationCheck) and the cap on a board-limited "likely" run
 *   again on what Claude read.
 */
class LocationRule
{
    /** @return array{skipped: int, restored: int} */
    public function apply(): array
    {
        $profile = Profile::current();
        $countries = $profile->remoteCountries();
        $result = ['skipped' => 0, 'restored' => 0];

        JobPosting::whereNotNull('allowed_countries')->whereNull('overridden_at')->where('stage', Stage::Inbox)
            ->whereDoesntHave('assessments', fn ($q) => $q->where('status', AssessmentStatus::Done))
            ->each(function (JobPosting $job) use ($countries, &$result) {
                $fits = Countries::allows($job->allowed_countries ?? [], $countries) !== false;

                if (! $fits && $job->skip_reason === null) {
                    $job->update(['skip_reason' => SkipReason::Location]);
                    $job->assessments()->where('status', AssessmentStatus::Waiting)->delete();
                    $result['skipped']++;
                } elseif ($fits && $job->skip_reason === SkipReason::Location) {
                    $job->update(['skip_reason' => null]);
                    if (! $job->assessments()->exists()) {
                        Assessments::queue($job);
                    }
                    $result['restored']++;
                }
            });

        JobPosting::with('latestVerdict')->whereNull('overridden_at')->where('stage', Stage::Inbox)
            ->whereHas('assessments', fn ($q) => $q->where('status', AssessmentStatus::Done))
            ->each(function (JobPosting $job) use ($profile, &$result) {
                $a = $job->latestVerdict;
                if (! $a || $a->status !== AssessmentStatus::Done || ! is_array($a->data)) {
                    return;
                }
                $data = $a->data;
                [$eligibility, $data['eligibility_cap']] = AssessmentRecorder::eligibility($data, $job, $profile);
                $data['location'] = LocationCheck::evaluate($profile, $data, $job);
                $a->update(['eligibility' => $eligibility, 'data' => $data]);

                $skip = AssessmentRecorder::skipReason($a->eligibility, $data['location']);
                if ($skip && $job->skip_reason === null) {
                    $job->update(['skip_reason' => $skip]);
                    $result['skipped']++;
                } elseif ($skip && $job->skip_reason->fromCheck()) {
                    $job->update(['skip_reason' => $skip]);
                } elseif (! $skip && $job->skip_reason?->fromCheck()) {
                    $job->update(['skip_reason' => null]);
                    $result['restored']++;
                }
            });

        return $result;
    }
}
