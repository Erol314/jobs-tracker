<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Enums\AssessmentStatus;
use App\Enums\MailStatus;
use App\Jobs\AssessJobPosting;
use App\Jobs\ClassifyReply;
use App\Jobs\ExtractCv;
use App\Jobs\GradePracticeAnswer;
use App\Jobs\MakePracticeQuestions;
use App\Jobs\RunClaudeCodeCoverLetter;
use App\Jobs\RunClaudeCodeGrading;
use App\Jobs\RunClaudeCodePractice;
use App\Jobs\RunClaudeCodeReplies;
use App\Jobs\SuggestKeywords;
use App\Jobs\WriteCoverLetter;
use App\Models\AppSetting;
use App\Models\CoverLetter;
use App\Models\CvVersion;
use App\Models\JobAssessment;
use App\Models\MailMessage;
use App\Models\PracticeAttempt;
use App\Models\PracticeSet;
use App\Models\Profile;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The owner's switch for everything that spends Claude tokens: job checks, replies, cover letters, CV reading and
 * keywords. While paused, ClaudeGateway and ClaudeCodeCli refuse to call Claude and the queue's jobs leave their rows
 * as they are; what the owner asks for meanwhile is queued as usual. Resuming hands all that held work out again.
 */
final class AiUse
{
    public const PAUSED_MESSAGE = 'AI use is paused. Resume it with the button in the side panel.';

    /** For Claude Code, which works through the app's MCP tools. */
    public const PAUSED_FOR_AGENTS = 'AI use is paused in the app. Stop here, check nothing, and tell the owner to '
        .'resume it first.';

    public static function paused(): bool
    {
        return AppSetting::current()->ai_paused_at !== null;
    }

    /** @throws AiPaused */
    public static function ensureNotPaused(): void
    {
        if (self::paused()) {
            throw new AiPaused;
        }
    }

    public static function pause(): void
    {
        $settings = AppSetting::current();
        if ($settings->ai_paused_at === null) {
            $settings->update(['ai_paused_at' => now()]);
        }
    }

    /** @return int how many held tasks were started again */
    public static function resume(): int
    {
        $settings = AppSetting::current();
        $since = $settings->ai_paused_at;
        if ($since === null) {
            return 0;
        }
        $settings->update(['ai_paused_at' => null]);

        // In one go: hundreds of separate writes would hold up the whole app.
        return DB::transaction(fn () => self::startApiWork() + self::startClaudeCodeRuns($settings)
            + self::startCvWork($since), 5);
    }

    /** A task may still be on the queue too; the jobs skip a row that is already done, so none is paid for twice. */
    private static function startApiWork(): int
    {
        $checks = JobAssessment::where('status', AssessmentStatus::Queued)->oldest('id')->get(['id']);
        foreach ($checks as $check) {
            AssessJobPosting::dispatch($check->id);
        }
        $replies = MailMessage::where('status', MailStatus::Queued)->oldest('id')->get(['id']);
        foreach ($replies as $reply) {
            ClassifyReply::dispatch($reply->id);
        }
        $letters = CoverLetter::where('status', AssessmentStatus::Queued)->oldest('id')->get(['id']);
        foreach ($letters as $letter) {
            WriteCoverLetter::dispatch($letter->id);
        }

        $sets = PracticeSet::where('status', AssessmentStatus::Queued)->oldest('id')->get(['id']);
        foreach ($sets as $set) {
            MakePracticeQuestions::dispatch($set->id);
        }

        $answers = PracticeAttempt::where('status', AssessmentStatus::Queued)->oldest('id')->get(['id']);
        foreach ($answers as $answer) {
            GradePracticeAnswer::dispatch($answer->id);
        }

        return $checks->count() + $replies->count() + $letters->count() + $sets->count() + $answers->count();
    }

    /** Only runs that were asked for; jobs that simply wait for the owner to press "Check now" keep waiting. */
    private static function startClaudeCodeRuns(AppSetting $settings): int
    {
        $checks = JobAssessment::where('status', AssessmentStatus::Waiting)->whereNotNull('run_requested_at')
            ->oldest('id')->get(['id', 'run_model']);
        JobAssessment::whereKey($checks->modelKeys())->update(['run_requested_at' => now()]);
        $byModel = $checks->groupBy(fn (JobAssessment $a) => $a->run_model ?? $settings->default_model);
        foreach ($byModel as $model => $group) {
            $ids = array_values($group->map(fn (JobAssessment $a) => $a->id)->all());
            Assessments::dispatchRuns($ids, (string) $model);
        }

        $replies = MailMessage::where('status', MailStatus::Waiting)->whereNotNull('run_requested_at')
            ->update(['run_requested_at' => now()]);
        if ($replies > 0) {
            RunClaudeCodeReplies::dispatch();
        }

        $letters = CoverLetter::where('status', AssessmentStatus::Waiting)->whereNotNull('run_requested_at')
            ->oldest('id')->get(['id']);
        foreach ($letters as $letter) {
            RunClaudeCodeCoverLetter::dispatch($letter->id, $settings->default_model);
        }

        $sets = PracticeSet::where('status', AssessmentStatus::Waiting)->whereNotNull('run_requested_at')
            ->oldest('id')->get(['id']);
        foreach ($sets as $set) {
            RunClaudeCodePractice::dispatch($set->id, $settings->default_model);
        }

        // Answers the owner asked to grade, one run per job as when they asked.
        $answers = PracticeAttempt::where('status', AssessmentStatus::Waiting)->whereNotNull('run_requested_at')
            ->oldest('id')->get(['id', 'job_posting_id']);
        PracticeAttempt::whereKey($answers->modelKeys())->update(['run_requested_at' => now()]);
        foreach ($answers->groupBy('job_posting_id') as $group) {
            RunClaudeCodeGrading::dispatch(array_values($group->map(fn (PracticeAttempt $a) => $a->id)->all()),
                $settings->default_model);
        }

        return $checks->count() + $replies + $letters->count() + $sets->count() + $answers->count();
    }

    /** The active CV, and any version saved during the pause, that Claude has not read or taken keywords from yet. */
    private static function startCvWork(CarbonInterface $since): int
    {
        if (! SuggestKeywords::apiAvailable()) {
            return 0; // Claude Code reads the CV itself at the next check
        }
        $activeId = Profile::current()->active_cv_version_id;
        $versions = CvVersion::where(fn ($q) => $q->where('id', $activeId)->orWhere('updated_at', '>=', $since))
            ->where(fn ($q) => $q->whereNull('details')->orWhereNull('keyword_suggestions'))->get();
        foreach ($versions as $version) {
            $version->startReading();
            $version->details === null
                ? ExtractCv::dispatch($version->id, true)
                : SuggestKeywords::dispatch($version->id, true);
        }

        return $versions->count();
    }
}
