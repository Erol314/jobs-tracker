<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Assessment\Rechecks;
use App\Board\StageRules;
use App\Discovery\ApplyLinks;
use App\Discovery\Board;
use App\Discovery\Boards;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Enums\ClosedReason;
use App\Enums\Eligibility;
use App\Enums\MailStatus;
use App\Enums\Stage;
use App\Models\AppSetting;
use App\Models\JobAssessment;
use App\Models\JobPosting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * @phpstan-type Card array{
 *     id: int, eligibility: string|null, fit_score: int|null, priority: bool, outside_hours: bool, ...<string, mixed>
 * }
 */
class BoardController extends Controller
{
    /** How long a card shows that a rule moved it, with Undo. */
    private const AUTO_MARK_HOURS = 24;

    /** Loaded once per request, on first use. */
    private ?StageRules $rules = null;

    /** @var array<string, Board>|null */
    private ?array $boards = null;

    public function index(Request $request): Response
    {
        $query = JobPosting::with([
            'company', 'latestVerdict',
            // Only its status: the verdict shown comes from latestVerdict.
            'latestAssessment' => fn (Relation $q) => $q->select([
                'job_assessments.id', 'job_assessments.job_posting_id', 'job_assessments.status',
                'job_assessments.in_batch',
            ]),
        ])->withCount([
            'mailMessages as replies_waiting' => fn (Builder $q) => $q->whereIn('status', [MailStatus::Waiting, MailStatus::Queued]),
            'mailMessages as replies_to_review' => fn (Builder $q) => $q->whereNotNull('suggested_stage')->whereNull('suggestion_handled_at'),
        ]);

        if ($request->query('view') === 'skipped') {
            return Inertia::render('Board', [
                'view' => 'skipped',
                'skipped' => $query->whereNotNull('skip_reason')->latest()->get()->map($this->card(...)),
                'closedReasons' => array_column(ClosedReason::cases(), 'value'),
            ]);
        }

        $jobs = $query->whereNull('skip_reason')->latest('stage_changed_at')->get()->groupBy(fn (JobPosting $j) => $j->stage->value);
        $lanes = [];
        foreach (Stage::cases() as $stage) {
            // Sorted as finished cards: each verdict's JSON is read once, not again in every comparison.
            $cards = $jobs->get($stage->value, new Collection)->toBase()->map($this->card(...));
            if ($stage === Stage::Inbox) {
                // Jobs with working hours outside the owner's window go to the bottom of the Inbox.
                $cards = $cards->sortBy(fn (array $c) => [$c['outside_hours'], $this->rank($c), -$this->sortScore($c)]);
            }
            $lanes[$stage->value] = $cards->values();
        }

        return Inertia::render('Board', [
            'view' => 'board',
            'lanes' => $lanes,
            'skipped_count' => JobPosting::whereNotNull('skip_reason')->count(),
            'waiting_count' => $this->waitingCount(),
            'recheck' => Rechecks::summary(),
            'closedReasons' => array_column(ClosedReason::cases(), 'value'),
        ]);
    }

    /** Claude Code mode: checks still waiting with no run started for them, for the "Check waiting" button. */
    private function waitingCount(): int
    {
        if (AppSetting::current()->assessment_mode !== AssessmentMode::ClaudeCode) {
            return 0;
        }

        return JobAssessment::where('status', AssessmentStatus::Waiting)
            ->where(fn (Builder $q) => $q->whereNull('run_requested_at')
                ->orWhere('updated_at', '<=', now()->subMinutes(JobAssessment::RUN_MINUTES)))
            ->count();
    }

    /** Points a priority country adds when ranking, as if the fit were that much higher. */
    private const PRIORITY_POINTS = 10;

    /** @param  Card  $card */
    private function sortScore(array $card): int
    {
        return ($card['fit_score'] ?? -1) + ($card['priority'] ? self::PRIORITY_POINTS : 0);
    }

    /**
     * Assessed jobs by eligibility; not yet assessed ones last.
     *
     * @param  Card  $card
     */
    private function rank(array $card): int
    {
        return Eligibility::tryFrom((string) $card['eligibility'])?->rank() ?? PHP_INT_MAX;
    }

    /** @return array{rule: string, from: string}|null */
    private function autoMove(JobPosting $job): ?array
    {
        $rule = $job->movedByRule();
        $old = $job->stage_changed_at->lt(now()->subHours(self::AUTO_MARK_HOURS));
        if ($rule === null || $job->stage_before === null || $old) {
            return null;
        }

        return ['rule' => $this->rules()->label($rule), 'from' => $job->stage_before->value];
    }

    /** @return Card */
    private function card(JobPosting $job): array
    {
        $a = $job->latestVerdict; // stays on the card while a new check is under way
        $verdict = $a?->verdict();
        $location = $a?->locationResult();

        return [
            'id' => $job->id,
            'title' => $job->title,
            'company' => $job->company?->name,
            'location' => $job->location_text,
            'source' => $job->source,
            'url' => ApplyLinks::for($job, $this->boards ??= Boards::all())[0]['url'] ?? null, // best place to apply
            'eligibility' => $a?->eligibility?->value,
            'fit_score' => $a?->fit_score,
            'remote_policy_type' => $verdict?->remotePolicy->type,
            'assessment_status' => $job->latestAssessment?->status->value,
            'assessment_in_batch' => $job->latestAssessment?->in_batch === true,
            'days_in_stage' => (int) $job->stage_changed_at->diffInDays(now()),
            'step' => $job->step?->value,
            'closed_reason' => $job->closed_reason?->value,
            'posting_closed' => $job->posting_closed_at !== null,
            'skip_reason' => $job->skip_reason?->value,
            'eligibility_reason' => $location->reason ?? $verdict?->eligibility->reason,
            'priority' => $location->priority ?? false,
            'ask_them' => $location->askThem ?? false,
            'notes' => $location->notes ?? [],
            'outside_hours' => $location->timezoneMismatch ?? false,
            'distance_km' => $location?->distanceKm,
            'quote' => $verdict?->eligibility->quote,
            'auto_move' => $this->autoMove($job),
            'suggestion' => $job->suggested_stage === null || $job->suggested_rule === null ? null : [
                'stage' => $job->suggested_stage->value,
                'closed_reason' => $job->suggested_closed_reason?->value,
                'rule' => $this->rules()->label($job->suggested_rule),
            ],
            'reminder' => $this->rules()->needsReminder($job),
            'reply' => match (true) {
                $job->replies_to_review > 0 => 'review',
                $job->replies_waiting > 0 => 'waiting',
                default => null,
            },
        ];
    }

    private function rules(): StageRules
    {
        return $this->rules ??= StageRules::load();
    }
}
