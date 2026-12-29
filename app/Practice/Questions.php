<?php

declare(strict_types=1);

namespace App\Practice;

use App\Assessment\AiUse;
use App\Assessment\Assessments;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Enums\Stage;
use App\Jobs\MakePracticeQuestions;
use App\Jobs\RunClaudeCodePractice;
use App\Models\AppSetting;
use App\Models\JobPosting;
use App\Models\PracticeAttempt;
use App\Models\PracticeItem;
use App\Models\PracticeSet;
use App\Models\Profile;
use App\Support\Text;

/** Asking for interview practice questions and saving Claude's answer: the same in API and Claude Code mode. */
class Questions
{
    /** A new set of questions for this job: sent to the API worker, or to Claude Code on this machine. */
    public static function request(JobPosting $job, ?string $focus = null): PracticeSet
    {
        $settings = AppSetting::current();
        $claudeCode = $settings->assessment_mode === AssessmentMode::ClaudeCode;
        $set = $job->practiceSets()->create([
            'cv_version_id' => Profile::current()->active_cv_version_id,
            'model' => $claudeCode ? Assessments::CLAUDE_CODE : $settings->default_model,
            'status' => $claudeCode ? AssessmentStatus::Waiting : AssessmentStatus::Queued,
            'run_requested_at' => $claudeCode ? now() : null,
            // Only an interview round says what the interview will probe; other steps leave the mix open.
            'step' => $job->step?->stage() === Stage::Interviewing ? $job->step : null,
            'focus' => $focus,
        ]);
        if (AiUse::paused()) {
            return $set; // marked; AiUse::resume() starts it
        }
        if ($claudeCode) {
            RunClaudeCodePractice::dispatch($set->id, $settings->default_model);
        } else {
            MakePracticeQuestions::dispatch($set->id);
        }

        return $set;
    }

    /**
     * What the job page shows: the latest request for questions, every question the job has (oldest first) with
     * its latest answers, how many answers still need grading and whether any is being graded.
     *
     * @return array{set: array<string, mixed>|null, items: list<array<string, mixed>>, ungraded: int, grading: bool}
     */
    public static function page(JobPosting $job, bool $paused): array
    {
        $set = $job->practiceSets()->latest('id')->first();
        $items = $job->practiceItems()->orderBy('position')
            ->with(['attempts' => fn ($q) => $q->latest('id')])->get();
        $attempts = $items->flatMap(fn (PracticeItem $i) => $i->attempts);
        $running = $attempts->filter(fn (PracticeAttempt $a) => $a->status === AssessmentStatus::Queued
            || $a->isRunning($paused));
        $ungraded = $attempts->filter(fn (PracticeAttempt $a) => in_array($a->status,
            [AssessmentStatus::Waiting, AssessmentStatus::Failed], true) && ! $a->isRunning($paused));

        return [
            'set' => $set === null ? null : [
                ...$set->only(['id', 'model', 'focus', 'error']),
                'status' => $set->status->value,
                'running' => $set->isRunning($paused),
            ],
            'items' => array_values($items->map(fn (PracticeItem $i) => [
                ...$i->toPage(),
                'attempts' => array_values($i->attempts->take(5)
                    ->map(fn (PracticeAttempt $a) => $a->toPage($paused))->all()),
                'tries' => $i->attempts->count(),
            ])->all()),
            'ungraded' => $ungraded->count(),
            'grading' => $running->isNotEmpty(),
        ];
    }

    /**
     * A job reached Interviewing: start its practice questions, unless it has some already or something the owner
     * must add first is missing (then the button on the job page says what).
     */
    public static function forInterview(JobPosting $job): void
    {
        if (self::blocker() === null && ! $job->practiceSets()->exists()) {
            self::request($job);
        }
    }

    /** Why questions cannot be asked for now, in a line the owner can act on; null when they can. */
    #[\NoDiscard]
    public static function blocker(): ?string
    {
        $settings = AppSetting::current();
        if (blank(Profile::current()->cv_text)) {
            return Text::t('Add your CV first: the questions are made from it.');
        }
        if ($settings->assessment_mode === AssessmentMode::Api && blank($settings->claude_api_key)) {
            return Text::t('Add your Claude API key in Settings → Claude.');
        }

        return null;
    }

    /**
     * Saves Claude's questions after the job's earlier ones, keeping only complete ones the job does not have yet.
     * The set is done once one is saved; with none it is left as it was.
     *
     * @param  array<mixed>  $data  Claude's answer, as sent: any key may be missing or of another type
     * @return int how many questions were saved
     */
    public static function save(PracticeSet $set, array $data, ?string $model = null): int
    {
        $text = fn (mixed $s): string => is_string($s) ? trim($s) : '';
        $key = fn (string $q): string => mb_strtolower(trim((string) preg_replace('/\W+/u', ' ', $q)));
        $job = $set->jobPosting;
        $orNull = fn (string $s): ?string => $s === '' ? null : $s;
        $seen = $job->practiceItems()->get(['question'])
            ->mapWithKeys(fn (PracticeItem $i) => [$key($i->question) => true])->all();
        $last = $job->practiceItems()->max('position');
        $position = is_numeric($last) ? (int) $last : 0;

        $rows = [];
        foreach (is_array($data['questions'] ?? null) ? $data['questions'] : [] as $q) {
            $q = is_array($q) ? $q : [];
            $question = $text($q['question'] ?? null);
            $points = array_values(array_filter(array_map($text, is_array($q['points'] ?? null) ? $q['points'] : []),
                fn (string $p) => $p !== ''));
            $type = $text($q['type'] ?? null);
            if ($question === '' || $points === [] || ! in_array($type, PracticeItem::TYPES, true)
                || isset($seen[$key($question)])) {
                continue;
            }
            $seen[$key($question)] = true;
            $difficulty = $text($q['difficulty'] ?? null);
            $rows[] = [
                'job_posting_id' => $job->id,
                'position' => ++$position,
                'skill' => $orNull(mb_substr($text($q['skill'] ?? null), 0, 100)) ?? $type,
                'requirement' => $orNull($text($q['requirement'] ?? null)),
                'type' => $type,
                'difficulty' => in_array($difficulty, PracticeItem::DIFFICULTIES, true) ? $difficulty : 'medium',
                'question' => $question,
                'why' => $orNull($text($q['why'] ?? null)),
                'points' => array_slice($points, 0, 8),
                'reference' => $orNull($text($q['reference'] ?? null)),
            ];
        }

        if ($rows === []) {
            return 0; // the caller decides: the API job fails the set, Claude Code is told to try again
        }
        foreach ($rows as $row) {
            $set->items()->create($row);
        }
        $set->update(['status' => AssessmentStatus::Done, 'model' => $model ?? $set->model, 'error' => null,
            'run_requested_at' => null]);

        return count($rows);
    }
}
