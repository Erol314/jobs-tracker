<?php

namespace App\CoverLetter;

use App\Assessment\Assessments;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Jobs\RunClaudeCodeCoverLetter;
use App\Jobs\WriteCoverLetter;
use App\Models\AppSetting;
use App\Models\CoverLetter;
use App\Models\JobPosting;
use App\Models\Profile;

/** Asking for a cover letter and saving Claude's answer: the same in API and Claude Code mode. */
class CoverLetters
{
    /**
     * A new letter for this job: sent to the API worker, or to Claude Code on this machine.
     *
     * @param  array{notes?: string|null, language?: string|null, length?: string|null, ...}  $wishes
     */
    public static function request(JobPosting $job, array $wishes): CoverLetter
    {
        $settings = AppSetting::current();
        $claudeCode = $settings->assessment_mode === AssessmentMode::ClaudeCode;
        $letter = $job->coverLetters()->create([
            'cv_version_id' => Profile::current()->active_cv_version_id,
            'model' => $claudeCode ? Assessments::CLAUDE_CODE : $settings->default_model,
            'status' => $claudeCode ? AssessmentStatus::Waiting : AssessmentStatus::Queued,
            'run_requested_at' => $claudeCode ? now() : null,
            'notes' => $wishes['notes'] ?? null,
            'language' => $wishes['language'] ?? null,
            'length' => $wishes['length'] ?? 'short',
        ]);
        if ($claudeCode) {
            RunClaudeCodeCoverLetter::dispatch($letter->id, $settings->default_model);
        } else {
            WriteCoverLetter::dispatch($letter->id);
        }

        return $letter;
    }

    /** Why a letter cannot be asked for now, in a line the owner can act on; null when it can. */
    public static function blocker(): ?string
    {
        $settings = AppSetting::current();
        if (blank(Profile::current()->cv_text)) {
            return __('Add your CV first: the letter is written from it.');
        }
        if ($settings->assessment_mode === AssessmentMode::Api && blank($settings->claude_api_key)) {
            return __('Add your Claude API key in Settings → Claude.');
        }

        return null;
    }

    /**
     * Saves Claude's answer, keeping only the fields the app knows.
     *
     * @param  array<string, mixed>  $data
     */
    public static function save(CoverLetter $letter, array $data, ?string $model = null): void
    {
        $strings = fn ($list) => array_values(array_filter(array_map(
            fn ($s) => is_string($s) ? trim($s) : null, is_array($list) ? $list : []), fn ($s) => filled($s)));
        $claims = [];
        foreach (is_array($data['claims'] ?? null) ? $data['claims'] : [] as $c) {
            if (is_array($c) && filled($c['sentence'] ?? null)) {
                $evidence = trim((string) ($c['cv_evidence'] ?? ''));
                $claims[] = ['sentence' => trim((string) $c['sentence']), 'cv_evidence' => $evidence];
            }
        }
        $text = trim((string) ($data['letter'] ?? ''));

        $letter->update([
            'status' => AssessmentStatus::Done,
            'model' => $model ?? $letter->model,
            'generated_text' => $text,
            'text' => $text,
            'data' => [
                'language' => is_string($data['language'] ?? null) ? $data['language'] : null,
                'claims' => $claims,
                'gaps' => $strings($data['gaps'] ?? []),
                'posting_asks' => $strings($data['posting_asks'] ?? []),
            ],
            'error' => null,
            'run_requested_at' => null,
        ]);
    }
}
