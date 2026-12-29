<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Assessment\AiUse;
use App\Enums\AssessmentMode;
use App\Enums\MailStatus;
use App\Enums\Stage;
use App\Mail\Replies;
use App\Mail\ReplySuggestion;
use App\Models\AppSetting;
use App\Models\MailAccount;
use App\Models\MailMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Replies found in Gmail, and the stage suggestions they carry. */
class RepliesController extends Controller
{
    private const RECENT_DAYS = 30;

    private const LIMIT = 50;

    public function index(): Response
    {
        $account = MailAccount::current();
        $rows = fn (Builder $query) => $this->rows($query, $account);
        $recent = fn () => MailMessage::where('received_at', '>=', now()->subDays(self::RECENT_DAYS));

        return Inertia::render('Replies/Index', [
            'account' => $account === null ? null : [
                'email' => $account->email,
                'provider' => $account->provider()->label(),
                'last_check_result' => $account->last_check_result,
                'last_synced_at' => $account->last_synced_at?->toIso8601String(),
                'last_error' => $account->last_error,
            ],
            'pending' => $rows(MailMessage::whereNotNull('suggested_stage')->whereNull('suggestion_handled_at')),
            'recent' => $rows($recent()->where('status', MailStatus::Classified)
                ->where(fn (Builder $q) => $q->whereNull('suggested_stage')->orWhereNotNull('suggestion_handled_at'))),
            'unmatched' => $rows($recent()->whereIn('status', [MailStatus::Unrelated, MailStatus::Failed])),
            'waiting' => $rows(MailMessage::whereIn('status', [MailStatus::Waiting, MailStatus::Queued])),
            'assessmentMode' => AppSetting::current()->assessment_mode->value,
        ]);
    }

    /**
     * @param  Builder<MailMessage>  $query
     * @return list<array<string, mixed>>
     */
    private function rows(Builder $query, ?MailAccount $account): array
    {
        $paused = AiUse::paused();

        return array_values($query->with('jobPosting.company')->latest('received_at')->limit(self::LIMIT)->get()
            ->map(fn (MailMessage $m) => $m->toRow($account, $paused))->all());
    }

    /** Sorts the waiting replies now: Claude Code mode starts Claude Code; API mode hands them to the queue. */
    public function sort(): RedirectResponse
    {
        if (AppSetting::current()->assessment_mode === AssessmentMode::ClaudeCode) {
            $count = Replies::sortInClaudeCode();
            $message = $count === 0 ? __('No replies are waiting.') : __('Claude Code is reading :count :replies…', ['count' => $count, 'replies' => Str::plural('reply', $count)]);
        } else {
            $count = Replies::resume();
            $message = $count === 0 ? __('No replies are waiting.') : __('Sorting :count :replies…', ['count' => $count, 'replies' => Str::plural('reply', $count)]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    public function accept(MailMessage $mailMessage): RedirectResponse
    {
        $job = $mailMessage->jobPosting;
        abort_unless($mailMessage->hasPendingSuggestion() && $job !== null, 422, 'This suggestion was already handled.');
        /** @var Stage $stage */
        $stage = $mailMessage->suggested_stage;
        $step = $mailMessage->suggested_step;
        $stillApplies = $mailMessage->category !== null
            && ReplySuggestion::for($mailMessage->category, $job->stage, $job->step)
                === [$stage, $mailMessage->suggested_closed_reason, $step];
        if (! $stillApplies) {
            // The job moved on since this email was sorted (another reply was accepted, or a manual move).
            $mailMessage->update(['suggestion_handled_at' => now()]);
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Not moved: the job is already :stage.', ['stage' => str_replace('_', ' ', $job->stage->value)])]);

            return back();
        }

        DB::transaction(function () use ($mailMessage, $job, $stage, $step) {
            if ($stage === $job->stage) {
                $job->moveToStep($step); // an acknowledgement for a job already in Applied
            } else {
                $job->moveTo($stage, $mailMessage->suggested_closed_reason, $step);
            }
            $mailMessage->update(['suggestion_handled_at' => now()]);
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Moved to :stage.', ['stage' => str_replace('_', ' ', $stage->value)])]);

        return back();
    }

    public function dismiss(MailMessage $mailMessage): RedirectResponse
    {
        $mailMessage->update(['suggestion_handled_at' => now()]);

        return back();
    }
}
