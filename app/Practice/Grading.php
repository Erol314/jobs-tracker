<?php

declare(strict_types=1);

namespace App\Practice;

use App\Assessment\AiUse;
use App\Assessment\Assessments;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Jobs\GradePracticeAnswer;
use App\Jobs\RunClaudeCodeGrading;
use App\Models\AppSetting;
use App\Models\JobPosting;
use App\Models\PracticeAttempt;
use App\Models\PracticeItem;

/**
 * Answering a practice question and grading the answer. API mode grades each answer at once; Claude Code mode keeps
 * the answers until the owner asks for them to be graded, then grades them in one run, because each run takes a
 * while to start.
 */
class Grading
{
    public static function answer(PracticeItem $item, string $answer): PracticeAttempt
    {
        $settings = AppSetting::current();
        $claudeCode = $settings->assessment_mode === AssessmentMode::ClaudeCode;
        $attempt = $item->attempts()->create([
            'job_posting_id' => $item->job_posting_id,
            'answer' => $answer,
            'model' => $claudeCode ? Assessments::CLAUDE_CODE : $settings->default_model,
            'status' => $claudeCode ? AssessmentStatus::Waiting : AssessmentStatus::Queued,
        ]);
        if (! $claudeCode && ! AiUse::paused()) {
            GradePracticeAnswer::dispatch($attempt->id);
        }

        return $attempt;
    }

    /**
     * Grades every answer of this job that is not graded yet: those waiting for a Claude Code run, and those whose
     * grading failed. Answers already being graded are left alone.
     *
     * @return int how many answers were sent
     */
    public static function gradeWaiting(JobPosting $job): int
    {
        $settings = AppSetting::current();
        $claudeCode = $settings->assessment_mode === AssessmentMode::ClaudeCode;
        $paused = AiUse::paused();
        $attempts = $job->practiceAttempts()
            ->whereIn('status', [AssessmentStatus::Waiting, AssessmentStatus::Failed])->oldest('id')->get()
            ->reject(fn (PracticeAttempt $a) => $a->isRunning($paused));
        if ($attempts->isEmpty()) {
            return 0;
        }

        PracticeAttempt::whereKey($attempts->modelKeys())->update($claudeCode
            ? ['status' => AssessmentStatus::Waiting, 'model' => Assessments::CLAUDE_CODE, 'error' => null,
                'run_requested_at' => now()]
            : ['status' => AssessmentStatus::Queued, 'model' => $settings->default_model, 'error' => null,
                'run_requested_at' => null]);
        if ($paused) {
            return $attempts->count(); // marked; AiUse::resume() starts them
        }
        if ($claudeCode) {
            RunClaudeCodeGrading::dispatch(array_values($attempts->map(fn (PracticeAttempt $a) => $a->id)->all()),
                $settings->default_model);
        } else {
            foreach ($attempts as $attempt) {
                GradePracticeAnswer::dispatch($attempt->id);
            }
        }

        return $attempts->count();
    }

    /**
     * The owner disagrees with a grade: it is graded again with their note, in both modes at once. The grade they
     * disagreed with is kept, the first one when they disagree more than once, so the prompts can be tuned later.
     */
    public static function dispute(PracticeAttempt $attempt, string $note): void
    {
        $settings = AppSetting::current();
        $claudeCode = $settings->assessment_mode === AssessmentMode::ClaudeCode;
        $attempt->update([
            'dispute' => $note,
            'first_grade' => $attempt->first_grade ?? ['score' => $attempt->score, 'feedback' => $attempt->feedback],
            'status' => $claudeCode ? AssessmentStatus::Waiting : AssessmentStatus::Queued,
            'model' => $claudeCode ? Assessments::CLAUDE_CODE : $settings->default_model,
            'run_requested_at' => $claudeCode ? now() : null,
            'error' => null,
        ]);
        if (AiUse::paused()) {
            return; // marked; AiUse::resume() starts it
        }
        if ($claudeCode) {
            RunClaudeCodeGrading::dispatch([$attempt->id], $settings->default_model);
        } else {
            GradePracticeAnswer::dispatch($attempt->id);
        }
    }

    /**
     * Saves Claude's grade. A point counts as covered only when its quote is really in the answer, so a grader that
     * imagines what the job seeker said cannot credit it.
     *
     * @param  array<mixed>  $data  Claude's grade, as sent: any key may be missing or of another type
     * @return bool false when the grade has no valid score, and nothing was saved
     */
    public static function save(PracticeAttempt $attempt, array $data, ?string $model = null): bool
    {
        $score = $data['score'] ?? null;
        if (! is_int($score) || $score < 1 || $score > 4) {
            return false;
        }
        $text = fn (mixed $s): string => is_string($s) ? trim($s) : '';
        // Case, spaces and punctuation do not count: graders often tidy a quote up.
        $plain = fn (string $s): string => mb_strtolower(trim(
            (string) preg_replace('/[\s"“”‘’\'.,;:!?…]+/u', ' ', $s),
        ));
        $answer = $plain($attempt->answer);

        $covered = [];
        foreach (is_array($data['covered'] ?? null) ? $data['covered'] : [] as $c) {
            $c = is_array($c) ? $c : [];
            $point = $text($c['point'] ?? null);
            $quote = $text($c['quote'] ?? null);
            if ($point !== '' && $plain($quote) !== '' && str_contains($answer, $plain($quote))) {
                $covered[] = ['point' => $point, 'quote' => $quote];
            }
        }
        $missed = array_values(array_filter(
            array_map($text, is_array($data['missed'] ?? null) ? $data['missed'] : []),
            fn (string $s) => $s !== '',
        ));

        $attempt->update([
            'status' => AssessmentStatus::Done,
            'model' => $model ?? $attempt->model,
            'score' => $score,
            'feedback' => [
                'covered' => $covered,
                'missed' => $missed,
                'next_step' => $text($data['next_step'] ?? null),
                'rewrite' => $text($data['rewrite'] ?? null),
            ],
            'error' => null,
            'run_requested_at' => null,
        ]);

        return true;
    }
}
