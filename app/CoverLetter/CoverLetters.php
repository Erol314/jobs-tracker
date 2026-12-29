<?php

declare(strict_types=1);

namespace App\CoverLetter;

use App\Assessment\AiUse;
use App\Assessment\Assessments;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Jobs\RunClaudeCodeCoverLetter;
use App\Jobs\WriteCoverLetter;
use App\Models\AppSetting;
use App\Models\CoverLetter;
use App\Models\JobPosting;
use App\Models\Profile;
use App\Support\Text;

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
        if (AiUse::paused()) {
            return $letter; // marked; AiUse::resume() starts it
        }
        if ($claudeCode) {
            RunClaudeCodeCoverLetter::dispatch($letter->id, $settings->default_model);
        } else {
            WriteCoverLetter::dispatch($letter->id);
        }

        return $letter;
    }

    /** Why a letter cannot be asked for now, in a line the owner can act on; null when it can. */
    #[\NoDiscard]
    public static function blocker(): ?string
    {
        $settings = AppSetting::current();
        if (blank(Profile::current()->cv_text)) {
            return Text::t('Add your CV first: the letter is written from it.');
        }
        if ($settings->assessment_mode === AssessmentMode::Api && blank($settings->claude_api_key)) {
            return Text::t('Add your Claude API key in Settings → Claude.');
        }

        return null;
    }

    /**
     * Saves Claude's answer, keeping only the fields the app knows.
     *
     * @param  array<mixed>  $data  Claude's answer, as sent: any key may be missing or of another type
     */
    public static function save(CoverLetter $letter, array $data, ?string $model = null): void
    {
        $text = fn (mixed $s): string => is_string($s) ? trim($s) : '';
        $strings = fn (mixed $list) => array_values(array_filter(
            array_map($text, is_array($list) ? $list : []),
            fn (string $s) => $s !== '',
        ));
        $claims = [];
        foreach (is_array($data['claims'] ?? null) ? $data['claims'] : [] as $c) {
            $sentence = is_array($c) ? $text($c['sentence'] ?? null) : '';
            if ($sentence !== '') {
                $claims[] = ['sentence' => $sentence, 'cv_evidence' => $text($c['cv_evidence'] ?? null)];
            }
        }
        $letterText = $text($data['letter'] ?? null);

        $letter->update([
            'status' => AssessmentStatus::Done,
            'model' => $model ?? $letter->model,
            'generated_text' => $letterText,
            'text' => $letterText,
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
