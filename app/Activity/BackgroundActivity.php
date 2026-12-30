<?php

declare(strict_types=1);

namespace App\Activity;

use App\Assessment\AiUse;
use App\Discovery\Boards;
use App\Enums\AssessmentStatus;
use App\Enums\MailStatus;
use App\Jobs\AssessJobPosting;
use App\Jobs\SuggestKeywords;
use App\Models\AiCall;
use App\Models\CvVersion;
use App\Models\JobAssessment;
use App\Models\JobBoard;
use App\Models\JobPosting;
use App\Models\MailMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What the app is doing in the background right now, for the bar at the top of every page. Pages ask this one small
 * question instead of reloading themselves, and reload only when `version` says that something they show has changed.
 *
 * @phpstan-type Task array{key: string, label: string, percent: int|null}
 */
final class BackgroundActivity
{
    /** @return array{paused: bool, stalled: bool, tasks: list<Task>, version: string} */
    public static function current(): array
    {
        $paused = AiUse::paused();
        $tasks = [...self::boards(), ...($paused ? [] : [...self::cv(), ...self::checks(), ...self::replies()])];
        $stalled = $tasks !== [] && QueueWorker::missing();

        return [
            'paused' => $paused,
            'stalled' => $stalled, // there is work, and no worker running to do it
            'tasks' => $tasks,
            'version' => self::version([$paused, $stalled, array_column($tasks, 'key')]),
        ];
    }

    /** @return list<Task> */
    private static function boards(): array
    {
        $names = Boards::all();
        $tasks = [];
        foreach (JobBoard::where('status', '!=', JobBoard::IDLE)->get() as $state) {
            if (! $state->isActive() || ! isset($names[$state->key])) {
                continue;
            }
            $tasks[] = [
                'key' => "board:{$state->key}",
                'label' => $names[$state->key]->name().': '.($state->progress['step'] ?? 'fetching'),
                'percent' => $state->status === JobBoard::RUNNING ? $state->progress['percent'] ?? 0 : null,
            ];
        }

        return $tasks;
    }

    /** @return list<Task> */
    private static function cv(): array
    {
        if (! SuggestKeywords::apiAvailable()) {
            return [];
        }
        $versions = CvVersion::whereNull('read_error')
            ->where('updated_at', '>', now()->subMinutes(CvVersion::READ_MINUTES))
            ->where(fn (Builder $q) => $q->whereNull('details')->orWhereNull('keyword_suggestions'))
            ->get(['id', 'details']);

        return match (true) {
            $versions->isEmpty() => [],
            $versions->contains(fn (CvVersion $v) => $v->details === null) => [
                ['key' => 'cv', 'label' => 'Claude is reading your CV', 'percent' => null],
            ],
            default => [['key' => 'keywords', 'label' => 'Claude is picking keywords from your CV', 'percent' => null]],
        };
    }

    /** @return list<Task> */
    private static function checks(): array
    {
        $open = JobAssessment::where(fn (Builder $q) => $q
            // Held until tomorrow by the daily limit: nothing happens to those now.
            // A check held for the Batch API is not under way either: its answer takes up to a day.
            ->where(fn (Builder $q) => $q->where('status', AssessmentStatus::Queued)->where('in_batch', false)
                ->where(fn (Builder $q) => $q->whereNull('error')
                    ->orWhere('error', '!=', AssessJobPosting::DAILY_LIMIT)
                    ->orWhere('updated_at', '<', today())))
            ->orWhere(fn (Builder $q) => $q->where('status', AssessmentStatus::Waiting)
                ->whereNotNull('run_requested_at')
                ->where('updated_at', '>', now()->subMinutes(JobAssessment::RUN_MINUTES))));
        $count = $open->count();
        if ($count === 0) {
            return [];
        }
        // Finished since the oldest of these was asked for: they belong to the same batch.
        $asked = $open->min(DB::raw('coalesce(run_requested_at, created_at)'));
        $done = JobAssessment::whereIn('status', [AssessmentStatus::Done, AssessmentStatus::Failed])
            ->where('updated_at', '>=', $asked)->count();

        return [[
            'key' => 'checks',
            'label' => "Claude is checking {$count} ".Str::plural('job', $count),
            'percent' => $done > 0 ? (int) floor(100 * $done / ($done + $count)) : null,
        ]];
    }

    /** @return list<Task> */
    private static function replies(): array
    {
        $count = MailMessage::where('status', MailStatus::Queued)
            ->orWhere(fn (Builder $q) => $q->where('status', MailStatus::Waiting)
                ->whereNotNull('run_requested_at')
                ->where('updated_at', '>', now()->subMinutes(JobAssessment::RUN_MINUTES)))->count();

        return $count === 0 ? [] : [[
            'key' => 'replies',
            'label' => "Claude is reading {$count} ".Str::plural('reply', $count),
            'percent' => null,
        ]];
    }

    /**
     * Changes whenever a page could show something new: a verdict, a new job, a sorted reply, a finished fetch, a
     * recorded AI call.
     *
     * @param  list<mixed>  $state  what changes by itself, with time: a run given up, a worker that is missing
     */
    private static function version(array $state): string
    {
        $last = fn (Model $model) => $model->newQuery()->toBase()
            ->selectRaw('count(*) as n, max(updated_at) as at')->first();
        $statuses = fn (Model $model) => $model->newQuery()->toBase()->selectRaw('status, count(*) as n')
            ->groupBy('status')->orderBy('status')->pluck('n', 'status');

        return hash('xxh128', (string) json_encode([
            $state,
            $last(new JobAssessment), $statuses(new JobAssessment),
            $last(new JobPosting), $last(new MailMessage), $statuses(new MailMessage), $last(new CvVersion),
            AiCall::toBase()->selectRaw('count(*) as n, max(id) as id')->first(), // the AI meter
            JobBoard::orderBy('key')->toBase()->get(['key', 'status', 'last_run_at', 'enabled']),
        ]));
    }
}
