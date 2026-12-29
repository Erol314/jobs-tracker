<?php

declare(strict_types=1);

namespace App\Board;

use App\Enums\AssessmentStatus;
use App\Enums\ClosedReason;
use App\Enums\Eligibility;
use App\Enums\EventType;
use App\Enums\ReplyCategory;
use App\Enums\RuleMode;
use App\Enums\SkipReason;
use App\Enums\Stage;
use App\Enums\StageRule;
use App\Enums\Step;
use App\Mail\ReplySuggestion;
use App\Models\AppSetting;
use App\Models\JobEvent;
use App\Models\JobPosting;
use App\Models\MailMessage;
use Illuminate\Database\Eloquent\Builder;

/**
 * Moves jobs between stages on their own, by the rules set in Settings → Automation. One method per trigger.
 *
 * Safety, for every rule: a rule only moves a job forward, or to Closed (the one way back: a check rule takes back
 * its own move when a new check no longer passes the job, see takeBack()); it never puts a job back into a stage the
 * owner moved it out of by hand; it never touches an auto-skipped job; nothing leaves Interviewing or Offer without
 * the owner (a rejection or offer email may only suggest it). Each trigger matches at most one rule per job.
 */
final class StageRules
{
    /** Stages where the owner is in talks with the employer. */
    private const TALKS = [Stage::Interviewing, Stage::Offer];

    /** @param array<string, array{mode: RuleMode, fit?: int, days?: int}> $rules */
    private function __construct(private array $rules) {}

    public static function load(): self
    {
        return new self(self::merge(AppSetting::current()->stage_rules ?? []));
    }

    /**
     * Each rule's stored settings over its defaults, with unknown keys and values dropped.
     *
     * @param  array<mixed>  $stored  as saved in app settings; any key may be missing or of another type
     * @return array<string, array{mode: RuleMode, fit?: int, days?: int}>
     */
    #[\NoDiscard]
    public static function merge(array $stored): array
    {
        $rules = [];
        foreach (StageRule::cases() as $rule) {
            $saved = is_array($stored[$rule->value] ?? null) ? $stored[$rule->value] : [];
            $mode = is_string($saved['mode'] ?? null) ? RuleMode::tryFrom($saved['mode']) : null;
            $rules[$rule->value] = ['mode' => in_array($mode, $rule->modes(), true) ? $mode : $rule->defaultMode()];
            foreach ($rule->defaultNumbers() as $key => $default) {
                $rules[$rule->value][$key] = is_numeric($saved[$key] ?? null) ? (int) $saved[$key] : $default;
            }
        }

        return $rules;
    }

    public function mode(StageRule $rule): RuleMode
    {
        return $this->rules[$rule->value]['mode'] ?? $rule->defaultMode();
    }

    /** @param 'fit'|'days' $key */
    public function number(StageRule $rule, string $key): int
    {
        return $this->rules[$rule->value][$key] ?? 0;
    }

    /** The rule as the timeline names it, with its current numbers. */
    public function label(StageRule $rule): string
    {
        return $rule->label($this->number($rule, 'fit'), $this->number($rule, 'days'));
    }

    /** @return array<string, array{mode: RuleMode, fit?: int, days?: int}> */
    public function all(): array
    {
        return $this->rules;
    }

    /** Rules 1 and 2: a check finished. Call after the check's skip decision is saved. */
    public function afterAssessment(JobPosting $job): ?RuleMode
    {
        $rule = $this->assessmentRule($job);

        return $rule === null ? null : $this->apply($job, $rule, Stage::ToApply);
    }

    /** Which check rule matches a job in the Inbox, whatever its mode. */
    private function assessmentRule(JobPosting $job): ?StageRule
    {
        $a = $job->latestAssessment()->first();
        if ($job->stage !== Stage::Inbox || $job->skip_reason !== null || $a?->status !== AssessmentStatus::Done) {
            return null;
        }
        $fit = $a->fit_score ?? -1;

        return match (true) {
            $a->eligibility === Eligibility::Eligible && $fit >= $this->number(StageRule::EligibleFit, 'fit')
                && $a->locationResult()?->timezoneMismatch !== true => StageRule::EligibleFit,
            $a->eligibility === Eligibility::Likely
                && $fit >= $this->number(StageRule::LikelyFit, 'fit') => StageRule::LikelyFit,
            default => null,
        };
    }

    /**
     * A new check would skip a job that a check rule moved to To apply, and the owner has not moved it since: the
     * rule's reason is gone, so the rule takes its move back and the job goes back to the Inbox, to be skipped there.
     * A job the owner moved stays where it is.
     */
    public function takeBack(JobPosting $job, SkipReason $skip): bool
    {
        $rule = $job->movedByRule();
        if (! in_array($rule, [StageRule::EligibleFit, StageRule::LikelyFit], true)
            || $job->stage !== Stage::ToApply || $job->stage_before !== Stage::Inbox) {
            return false;
        }
        $job->moveTo(Stage::Inbox, rule: [$rule, 'the new check skips it, '.str_replace('_', ' ', $skip->value)]);

        return true;
    }

    /**
     * The Inbox jobs the check rules would move or suggest now: for "apply to the jobs already there".
     *
     * @return list<JobPosting>
     */
    public function existingMatches(): array
    {
        $jobs = JobPosting::where('stage', Stage::Inbox)->whereNull('skip_reason')->orderBy('id')->get();

        return array_values($jobs->filter(function (JobPosting $job) {
            $rule = $this->assessmentRule($job);

            return $rule !== null && $this->wouldAct($job, $rule, Stage::ToApply) !== null;
        })->all());
    }

    /** @return int how many jobs were moved or got a suggestion */
    public function applyToExisting(): int
    {
        $changed = 0;
        foreach ($this->existingMatches() as $job) {
            $changed += $this->afterAssessment($job) === null ? 0 : 1;
        }

        return $changed;
    }

    /** Rule 5: the owner logged that a CV was sent. */
    public function afterEvent(JobEvent $event): ?RuleMode
    {
        $job = $event->jobPosting;
        if ($event->type !== EventType::CvSent || ! in_array($job->stage, [Stage::Inbox, Stage::ToApply], true)) {
            return null;
        }

        return $this->apply($job, StageRule::ApplicationSent, Stage::Applied);
    }

    /**
     * Rules 5–8 and 10: Claude sorted an email about the job. Stores the suggestion on the email, or makes the move
     * when the rule is on Auto and allowed to.
     */
    public function afterReply(MailMessage $message, JobPosting $job): void
    {
        /** @var ReplyCategory $category */
        $category = $message->category;
        $target = ReplySuggestion::for($category, $job->stage, $job->step);
        $rule = ReplySuggestion::rule($category, $job->stage);
        if ($target === null || $rule === null || $this->mode($rule) === RuleMode::Off) {
            $message->update(['suggested_stage' => null, 'suggested_closed_reason' => null, 'suggested_step' => null]);

            return;
        }
        [$stage, $reason, $step] = $target;
        $fields = ['suggested_stage' => $stage, 'suggested_closed_reason' => $reason, 'suggested_step' => $step];
        $auto = $this->mode($rule) === RuleMode::Auto && $job->skip_reason === null && self::onward($job->stage, $stage)
            && ! $job->ownerLeft($stage) && ! in_array($job->stage, self::TALKS, true);
        if ($auto) {
            $this->move($job, $rule, $stage, $reason, $step);
            $fields['suggestion_handled_at'] = now();
        }
        $message->update($fields);
    }

    /**
     * Rules 4 and 9, run once a day: jobs left in the Inbox, and applications nobody answered.
     *
     * @return int how many jobs were moved or got a suggestion
     */
    public function daily(): int
    {
        $n = 0;
        $stale = now()->subDays($this->number(StageRule::StaleInbox, 'days'));
        $inbox = JobPosting::where('stage', Stage::Inbox)->whereNull('skip_reason')
            ->where('stage_changed_at', '<=', $stale)
            ->whereDoesntHave('events', fn (Builder $q) => $q->where('occurred_at', '>', $stale));
        foreach ($this->mode(StageRule::StaleInbox) === RuleMode::Off ? [] : $inbox->get() as $job) {
            $mode = $this->apply($job, StageRule::StaleInbox, Stage::Closed, ClosedReason::NotInterested);
            $n += $mode === null ? 0 : 1;
        }

        // An answer since applying, other than "we got it", means the employer is not silent.
        $silent = now()->subDays($this->number(StageRule::Ghosted, 'days'));
        $applied = JobPosting::where('stage', Stage::Applied)->where('stage_changed_at', '<=', $silent)
            ->whereDoesntHave('mailMessages', fn (Builder $q) => $q
                ->whereColumn('received_at', '>=', 'job_postings.stage_changed_at')
                ->where(fn (Builder $q) => $q->whereNull('category')
                    ->orWhere('category', '!=', ReplyCategory::Acknowledgement)));
        foreach ($this->mode(StageRule::Ghosted) === RuleMode::Off ? [] : $applied->get() as $job) {
            $n += $this->apply($job, StageRule::Ghosted, Stage::Closed, ClosedReason::Ghosted) === null ? 0 : 1;
        }

        return $n;
    }

    /** Rule 11: the card shows a reminder, nothing moves. */
    public function needsReminder(JobPosting $job): bool
    {
        return $job->stage === Stage::ToApply && $this->mode(StageRule::ApplyReminder) === RuleMode::On
            && $job->stage_changed_at->lte(now()->subDays($this->number(StageRule::ApplyReminder, 'days')));
    }

    /** Moves the job or puts a suggestion on it, as the rule's mode says. Null when nothing changed. */
    private function apply(JobPosting $job, StageRule $rule, Stage $to, ?ClosedReason $reason = null): ?RuleMode
    {
        $mode = $this->wouldAct($job, $rule, $to);
        if ($mode === RuleMode::Auto) {
            $this->move($job, $rule, $to, $reason);
        } elseif ($mode === RuleMode::Suggest) {
            $job->update(['suggested_stage' => $to, 'suggested_closed_reason' => $reason, 'suggested_rule' => $rule]);
        }

        return $mode;
    }

    /** What the rule would do to the job now (Auto or Suggest), or null when it must leave the job alone. */
    private function wouldAct(JobPosting $job, StageRule $rule, Stage $to): ?RuleMode
    {
        $mode = $this->mode($rule);
        $blocked = $mode === RuleMode::Off || $job->skip_reason !== null || $job->ownerLeft($to)
            || ! self::onward($job->stage, $to) || $to === $job->stage
            || in_array($rule->value, $job->dismissed_rules ?? [], true)
            || (in_array($job->stage, self::TALKS, true) && ! $rule->mayLeaveTalks());
        if ($blocked) {
            return null;
        }
        if ($mode === RuleMode::Auto && ! in_array($job->stage, self::TALKS, true)) {
            return RuleMode::Auto;
        }

        return $job->suggested_rule === $rule && $job->suggested_stage === $to ? null : RuleMode::Suggest;
    }

    /** Forward in the funnel, or to Closed from anywhere open; staying put is for a step change. */
    private static function onward(Stage $from, Stage $to): bool
    {
        $order = Stage::cases();

        return $from !== Stage::Closed
            && ($to === Stage::Closed || array_search($to, $order, true) >= array_search($from, $order, true));
    }

    private function move(
        JobPosting $job, StageRule $rule, Stage $to, ?ClosedReason $reason = null, ?Step $step = null,
    ): void {
        if ($to === $job->stage) {
            $job->moveToStep($step, $this->label($rule));
        } else {
            $job->moveTo($to, $reason, $step, [$rule, $this->label($rule)]);
        }
    }
}
