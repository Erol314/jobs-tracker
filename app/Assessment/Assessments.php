<?php

declare(strict_types=1);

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
    /** Model name stored on assessments that wait for Claude Code; replaced by the model that answered. */
    public const CLAUDE_CODE = 'claude-code';

    /** @param  bool  $canWait  nobody waits for this check (found jobs, bulk re-checks): it may go in a batch */
    public static function queue(JobPosting $job, ?string $model = null, bool $canWait = false): JobAssessment
    {
        $settings = AppSetting::current();
        if ($settings->assessment_mode === AssessmentMode::ClaudeCode) {
            return $job->assessments()->create(['model' => self::CLAUDE_CODE, 'status' => AssessmentStatus::Waiting]);
        }

        $inBatch = $canWait && BatchChecks::on();
        $assessment = $job->assessments()->create([
            'model' => $model ?? $settings->default_model,
            'status' => AssessmentStatus::Queued,
            'in_batch' => $inBatch,
        ]);
        if (! $inBatch) { // else BatchChecks::send() sends it
            AssessJobPosting::dispatch($assessment->id);
        }

        return $assessment;
    }

    /**
     * Claude Code mode: start Claude Code on this machine for these waiting checks now (all waiting ones when empty),
     * instead of waiting for the owner to run the command. While AI use is paused they are only marked: the run starts
     * when the owner resumes (AiUse::resume).
     *
     * @param  list<int>  $assessmentIds
     */
    public static function runInClaudeCode(array $assessmentIds = [], ?string $model = null): int
    {
        $ids = JobAssessment::where('status', AssessmentStatus::Waiting)->oldest('id')
            ->when($assessmentIds, fn ($q, array $ids) => $q->whereIn('id', $ids))
            ->get(['id'])->map(fn (JobAssessment $a) => $a->id)->all();
        if ($ids === []) {
            return 0;
        }

        JobAssessment::whereIn('id', $ids)
            ->update(['run_requested_at' => now(), 'run_model' => $model, 'error' => null]);
        if (! AiUse::paused()) {
            self::dispatchRuns(array_values($ids), $model);
        }

        return count($ids);
    }

    /**
     * One run per batch, so no run outgrows Claude's context or its time limit, and a failed run loses one batch.
     *
     * @param  list<int>  $ids
     */
    public static function dispatchRuns(array $ids, ?string $model): void
    {
        $settings = AppSetting::current();
        $size = max(1, min($settings->claude_code_batch_size, RunClaudeCodeCheck::MAX_BATCH_SIZE));
        foreach (array_chunk($ids, $size) as $batch) {
            RunClaudeCodeCheck::dispatch($batch, $model ?? $settings->default_model);
        }
    }

    /**
     * After switching to Claude Code: it takes over the checks the API has not done yet. Not those already sent in a
     * batch: their answers come back from Anthropic anyway.
     */
    public static function takeBackFromApi(): void
    {
        $ids = array_values(JobAssessment::where('status', AssessmentStatus::Queued)->whereNull('batch_id')
            ->oldest('id')->get(['id'])->map(fn (JobAssessment $a) => $a->id)->all());
        if ($ids !== []) {
            JobAssessment::whereIn('id', $ids)
                ->update(['status' => AssessmentStatus::Waiting, 'model' => self::CLAUDE_CODE, 'in_batch' => false]);
            self::runInClaudeCode($ids);
        }
    }

    /** After switching to the API: send the jobs still waiting for Claude Code to the worker. Returns how many. */
    public static function sendWaitingToApi(): int
    {
        $settings = AppSetting::current();
        $cv = Profile::current()->activeCv;
        if ($cv !== null && $cv->details === null) {
            ExtractCv::queueIfApi($cv);
        }
        $inBatch = BatchChecks::on();
        $waiting = JobAssessment::where('status', AssessmentStatus::Waiting)->get();
        foreach ($waiting as $assessment) {
            $assessment->update(['status' => AssessmentStatus::Queued, 'model' => $settings->default_model,
                'in_batch' => $inBatch]);
            if (! $inBatch) {
                AssessJobPosting::dispatch($assessment->id);
            }
        }

        return $waiting->count();
    }
}
