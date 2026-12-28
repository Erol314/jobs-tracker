<?php

namespace App\Assessment;

use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Jobs\AssessJobPosting;
use App\Jobs\ExtractCv;
use App\Jobs\RunClaudeCodeCheck;
use App\Models\AppSetting;
use App\Models\JobAssessment;
use App\Models\JobPosting;
use App\Models\Profile;

class Assessments
{
    /** Model name stored on assessments that wait for an agent CLI; replaced by the model that answered. */
    public const CLAUDE_CODE = 'claude-code';

    public static function queue(JobPosting $job, ?string $model = null): JobAssessment
    {
        $settings = AppSetting::current();
        if ($settings->assessment_mode === AssessmentMode::AgentCli) {
            return $job->assessments()->create(['model' => self::CLAUDE_CODE, 'status' => AssessmentStatus::Waiting]);
        }

        $assessment = $job->assessments()->create([
            'provider_id' => $settings->active_provider_id,
            'model' => $model ?? $settings->effectiveDefaultModel(),
            'status' => AssessmentStatus::Queued,
        ]);
        AssessJobPosting::dispatch($assessment->id);

        return $assessment;
    }

    /**
     * Agent CLI mode: start Claude Code on this machine for these waiting checks now (all waiting ones when empty),
     * instead of waiting for the owner to run the command.
     *
     * @param  list<int>  $assessmentIds
     */
    public static function runInClaudeCode(array $assessmentIds = [], ?string $model = null): int
    {
        $ids = JobAssessment::where('status', AssessmentStatus::Waiting)->oldest('id')
            ->when($assessmentIds, fn ($q, array $ids) => $q->whereIn('id', $ids))
            ->pluck('id')->map(intval(...))->all();
        if ($ids === []) {
            return 0;
        }

        JobAssessment::whereIn('id', $ids)->update(['run_requested_at' => now(), 'error' => null]);
        // One run per batch, so no run outgrows the CLI's context or its time limit, and a failed run loses one batch.
        $settings = AppSetting::current();
        $size = max(1, min($settings->claude_code_batch_size, RunClaudeCodeCheck::MAX_BATCH_SIZE));
        foreach (array_chunk($ids, $size) as $batch) {
            RunClaudeCodeCheck::dispatch($batch, $model ?? $settings->default_model);
        }

        return count($ids);
    }

    /** After switching to the API: send the jobs still waiting for an agent CLI to the worker. Returns how many. */
    public static function sendWaitingToApi(): int
    {
        $settings = AppSetting::current();
        $cv = Profile::current()->activeCv;
        if ($cv && $cv->details === null) {
            ExtractCv::queueIfApi($cv);
        }
        $waiting = JobAssessment::where('status', AssessmentStatus::Waiting)->get();
        foreach ($waiting as $assessment) {
            $assessment->update([
                'status' => AssessmentStatus::Queued,
                'provider_id' => $settings->active_provider_id,
                'model' => $settings->effectiveDefaultModel(),
            ]);
            AssessJobPosting::dispatch($assessment->id);
        }

        return $waiting->count();
    }
}
