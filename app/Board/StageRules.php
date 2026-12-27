<?php

namespace App\Board;

use App\Enums\AssessmentStatus;
use App\Enums\ClosedReason;
use App\Enums\Eligibility;
use App\Enums\RuleMode;
use App\Enums\Stage;
use App\Enums\StageRule;
use App\Models\AppSetting;
use App\Models\JobPosting;

/**
 * Moves jobs between stages on their own, by the rules set in Settings → Automation. One method per trigger.
 *
 * Safety, for every rule: a rule only moves a job forward, or to Closed; it never puts a job back into a stage the
 * owner moved it out of by hand; it never touches an auto-skipped job. Each trigger matches at most one rule per job.
 */
final class StageRules
{
    /** @param array<string, array{mode: RuleMode, fit?: int, days?: int}> $rules */
    private function __construct(private array $rules) {}

    public static function load(): self
    {
        return new self(self::merge(AppSetting::current()->stage_rules ?? []));
    }

    /**
     * Each rule's stored settings over its defaults, with unknown keys and values dropped.
     *
     * @param  array<string, mixed>  $stored
     * @return array<string, array{mode: RuleMode, fit?: int, days?: int}>
     */
    public static function merge(array $stored): array
    {
        $rules = [];
        foreach (StageRule::cases() as $rule) {
            $saved = is_array($stored[$rule->value] ?? null) ? $stored[$rule->value] : [];
            $mode = RuleMode::tryFrom((string) ($saved['mode'] ?? ''));
            $rules[$rule->value] = ['mode' => in_array($mode, $rule->modes(), true) ? $mode : $rule->defaultMode()];
            foreach ($rule->defaultNumbers() as $key => $default) {
                $rules[$rule->value][$key] = is_numeric($saved[$key] ?? null) ? (int) $saved[$key] : $default;
            }
        }

        return $rules;
    }

    public function mode(StageRule $rule): RuleMode
    {
        return $this->rules[$rule->value]['mode'];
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
                && ! ($a->data['location']['timezone_mismatch'] ?? false) => StageRule::EligibleFit,
            $a->eligibility === Eligibility::Likely
                && $fit >= $this->number(StageRule::LikelyFit, 'fit') => StageRule::LikelyFit,
            default => null,
        };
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
            || in_array($rule->value, $job->dismissed_rules ?? [], true);
        if ($blocked) {
            return null;
        }
        if ($mode === RuleMode::Auto) {
            return RuleMode::Auto;
        }

        return $job->suggested_rule === $rule && $job->suggested_stage === $to ? null : RuleMode::Suggest;
    }

    /** Forward in the funnel, or to Closed from anywhere open. */
    private static function onward(Stage $from, Stage $to): bool
    {
        $order = Stage::cases();

        return $from !== Stage::Closed
            && ($to === Stage::Closed || array_search($to, $order, true) >= array_search($from, $order, true));
    }

    private function move(JobPosting $job, StageRule $rule, Stage $to, ?ClosedReason $reason = null): void
    {
        $job->moveTo($to, $reason, null, [$rule, $this->label($rule)]);
    }
}
