<?php

namespace App\Discovery;

use App\Assessment\Assessments;
use App\Enums\AssessmentStatus;
use App\Enums\SkipReason;
use App\Enums\Stage;
use App\Models\JobPosting;
use App\Models\Profile;

/**
 * Re-applies the location rule to saved jobs after the owner's countries change: a job limited to countries they
 * cannot work from is auto-skipped (and its waiting check dropped); one that fits again comes back and is checked.
 * Jobs the owner overrode, moved past the Inbox, or that Claude already judged are left alone.
 */
class LocationRule
{
    /** @return array{skipped: int, restored: int} */
    public function apply(): array
    {
        $countries = Profile::current()->workCountries();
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

        return $result;
    }
}
