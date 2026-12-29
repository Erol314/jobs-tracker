<?php

declare(strict_types=1);

namespace App\Usage;

use App\Enums\AiAction;
use App\Enums\AssessmentStatus;
use App\Models\JobAssessment;
use App\Models\JobPosting;

/**
 * What one call to Claude is for, so the ledger can say where the tokens went. A Claude Code run that checks several
 * jobs has one part for each; the call's tokens and cost are split evenly between them.
 */
final readonly class AiTask
{
    /** @param  non-empty-list<array{action: AiAction, job: JobPosting|null}>  $parts */
    private function __construct(public array $parts) {}

    public static function of(AiAction $action, ?JobPosting $job = null): self
    {
        return new self([['action' => $action, 'job' => $job]]);
    }

    /** @param  iterable<int, JobAssessment>  $assessments */
    public static function checks(iterable $assessments): self
    {
        $assessments = collect($assessments);
        // A job that already has a verdict is checked again: after a new CV, or by a stronger model.
        $judged = JobAssessment::whereIn('job_posting_id', $assessments->pluck('job_posting_id'))
            ->where('status', AssessmentStatus::Done)->whereNotIn('id', $assessments->pluck('id'))
            ->distinct()->pluck('job_posting_id')->flip();

        $parts = [];
        foreach ($assessments as $a) {
            $action = $judged->has($a->job_posting_id) ? AiAction::Recheck : AiAction::Check;
            $parts[] = ['action' => $action, 'job' => $a->jobPosting];
        }

        return $parts === [] ? self::of(AiAction::Check) : new self($parts);
    }

    public static function check(JobAssessment $assessment): self
    {
        return self::checks([$assessment]);
    }
}
