<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Enums\Stage;
use App\Models\AppSetting;
use App\Models\JobAssessment;
use App\Models\JobPosting;
use App\Models\Profile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Checks jobs again after the CV or the profile changed: a verdict is only as good as its CV. Only the Inbox and
 * To apply, where the verdict decides what the owner applies to; later stages keep theirs.
 */
final class Rechecks
{
    /**
     * What the owner is told before anything is spent. Jobs with a check under way are in neither number.
     *
     * @return array{outdated: int, total: int, model: string, left_today: int|null}
     */
    public static function summary(): array
    {
        $settings = AppSetting::current();
        $jobs = self::jobs();

        return [
            'outdated' => $jobs->filter()->count(),
            'total' => $jobs->count(),
            'model' => ClaudeModels::nameOf($settings->default_model),
            // Claude Code has no daily limit in this app; the subscription has its own.
            'left_today' => $settings->assessment_mode === AssessmentMode::Api
                ? max(0, $settings->max_assessments_per_day - JobAssessment::whereDate('called_at', today())->count())
                : null,
        ];
    }

    /** @return int how many checks were started */
    public static function start(bool $onlyOutdated): int
    {
        $ids = self::jobs()->when($onlyOutdated, fn (Collection $jobs) => $jobs->filter())->keys();

        // In one go: two writes for each of hundreds of jobs would hold up the whole app.
        return DB::transaction(function () use ($ids) {
            $waiting = [];
            foreach (JobPosting::whereIn('id', $ids)->latest('stage_changed_at')->get(['id']) as $job) {
                $assessment = $job->assessments()->where('status', AssessmentStatus::Waiting)->latest('id')->first()
                    ?? Assessments::queue($job, canWait: true);
                if ($assessment->status === AssessmentStatus::Waiting) {
                    $waiting[] = $assessment->id;
                }
            }
            if ($waiting !== []) {
                Assessments::runInClaudeCode($waiting);
            }

            return $ids->count();
        }, 5);
    }

    /**
     * The jobs a re-check is for, by id: true when Claude has not judged the job with the current profile and CV.
     *
     * @return Collection<int, bool>
     */
    private static function jobs(): Collection
    {
        $profile = Profile::current();
        $hash = $profile->verdictHash();
        // Verdicts from before the hash was kept: the time of the last profile or CV change has to do.
        $changed = max($profile->updated_at, $profile->activeCv?->updated_at);
        $checks = JobAssessment::whereIn('job_posting_id', self::open())
            ->orderBy('id')
            ->get(['id', 'job_posting_id', 'status', 'run_requested_at', 'updated_at', 'profile_hash', 'created_at'])
            ->groupBy('job_posting_id');

        $jobs = collect();
        foreach (self::open()->get() as $job) {
            $id = $job->id;
            /** @var Collection<int, JobAssessment> $own */
            $own = $checks->get($id, collect());
            $latest = $own->last();
            if ($latest?->status === AssessmentStatus::Queued || $latest?->isRunning() === true) {
                continue;
            }
            $verdict = $own->last(fn (JobAssessment $a) => $a->status === AssessmentStatus::Done);
            $jobs[$id] = match (true) {
                $verdict === null => true,
                $verdict->profile_hash !== null => $verdict->profile_hash !== $hash,
                default => $changed !== null && (bool) $verdict->created_at?->lt($changed),
            };
        }

        return $jobs;
    }

    /** @return Builder<JobPosting> */
    private static function open(): Builder
    {
        return JobPosting::whereNull('skip_reason')->whereIn('stage', [Stage::Inbox, Stage::ToApply])->select('id');
    }
}
