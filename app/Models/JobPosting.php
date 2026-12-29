<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AssessmentStatus;
use App\Enums\ClosedReason;
use App\Enums\DescriptionFormat;
use App\Enums\EventType;
use App\Enums\SkipReason;
use App\Enums\Stage;
use App\Enums\StageRule;
use App\Enums\Step;
use App\Practice\Questions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property list<string>|null $allowed_countries
 * @property list<array{source: string, url: string}>|null $also_seen the same job on other boards (Discovery)
 * @property list<string>|null $dismissed_rules StageRule values the owner said no to while the job is in its stage
 * @property-read int|null $replies_waiting from withCount on the board
 * @property-read int|null $replies_to_review from withCount on the board
 */
class JobPosting extends Model
{
    #[\Override]
    protected $guarded = ['id'];

    #[\Override]
    protected $attributes = ['stage' => 'inbox', 'source' => 'manual', 'description_format' => 'text'];

    #[\Override]
    protected function casts(): array
    {
        return [
            'stage' => Stage::class,
            'step' => Step::class,
            'closed_reason' => ClosedReason::class,
            'description_format' => DescriptionFormat::class,
            'skip_reason' => SkipReason::class,
            'posted_at' => 'datetime',
            'overridden_at' => 'datetime',
            'stage_changed_at' => 'datetime',
            'posting_closed_at' => 'datetime',
            'also_seen' => 'array',
            'allowed_countries' => 'array',
            'stage_before' => Stage::class,
            'step_before' => Step::class,
            'suggested_stage' => Stage::class,
            'suggested_closed_reason' => ClosedReason::class,
            'suggested_rule' => StageRule::class,
            'dismissed_rules' => 'array',
        ];
    }

    /**
     * A step that belongs to another stage is dropped: moving on starts the new stage without one. $rule names the
     * stage rule that made the move, with the label the timeline shows; null means the owner did. Any move ends a
     * suggestion and the dismissals made in the old stage. Reaching Interviewing starts the practice questions.
     *
     * @param  array{0: StageRule, 1: string}|null  $rule
     */
    public function moveTo(Stage $stage, ?ClosedReason $reason = null, ?Step $step = null, ?array $rule = null): void
    {
        $from = $this->stage;
        $this->update([
            'stage' => $stage,
            'step' => $step?->stage() === $stage ? $step : null,
            'closed_reason' => $stage === Stage::Closed ? $reason : null,
            'stage_changed_at' => now(),
            'stage_set_by' => $rule === null ? 'owner' : 'rule:'.$rule[0]->value,
            'stage_before' => $from,
            'step_before' => $this->step,
            'suggested_stage' => null,
            'suggested_closed_reason' => null,
            'suggested_rule' => null,
            'dismissed_rules' => null,
        ]);
        $this->events()->create([
            'type' => EventType::StageChanged,
            'body' => "{$from->value} → {$stage->value}".($rule === null ? '' : " (rule: {$rule[1]})"),
            'occurred_at' => now(),
        ]);
        if ($stage === Stage::Interviewing && $from !== Stage::Interviewing) {
            Questions::forInterview($this);
        }
    }

    /** The rule that made the last move, while the job has not moved since. */
    public function movedByRule(): ?StageRule
    {
        $by = (string) $this->stage_set_by;

        return str_starts_with($by, 'rule:')
            ? StageRule::tryFrom(substr($by, 5))
            : null;
    }

    /**
     * Puts a job a rule moved back where it was. Counts as the owner's move, so the rule does not move it again; on
     * an auto-skipped job it also means the owner disagrees with the skip, as when they move it on by hand.
     *
     * @return bool false when the last move was not a rule's
     */
    public function undoRuleMove(): bool
    {
        if ($this->movedByRule() === null || $this->stage_before === null) {
            return false;
        }
        $from = $this->stage;
        $this->update([
            'stage' => $this->stage_before,
            'step' => $this->step_before,
            'closed_reason' => null,
            'stage_changed_at' => now(),
            'stage_set_by' => 'owner',
            'stage_before' => $from,
            'step_before' => null,
            'suggested_stage' => null,
            'suggested_closed_reason' => null,
            'suggested_rule' => null,
            'dismissed_rules' => null,
            ...($this->skip_reason === null ? [] : ['skip_reason' => null, 'overridden_at' => now()]),
        ]);
        $this->events()->create([
            'type' => EventType::StageChanged,
            'body' => "{$from->value} → {$this->stage->value} (rule move undone)",
            'occurred_at' => now(),
        ]);

        return true;
    }

    /** The owner moved this job out of $stage by hand: a rule must not put it back. */
    public function ownerLeft(Stage $stage): bool
    {
        return $this->stage_set_by === 'owner' && $this->stage_before === $stage;
    }

    /** Sets the step inside the current stage; null clears it. $ruleLabel names the rule that did it, if one did. */
    public function moveToStep(?Step $step, ?string $ruleLabel = null): void
    {
        if ($step === $this->step) {
            return;
        }
        $this->update(['step' => $step]);
        $this->events()->create([
            'type' => EventType::StepChanged,
            'body' => ($step === null ? "{$this->stage->value}: no step" : "{$this->stage->value}: {$step->value}")
                .($ruleLabel === null ? '' : " (rule: {$ruleLabel})"),
            'occurred_at' => now(),
        ]);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return HasMany<JobAssessment, $this> */
    public function assessments(): HasMany
    {
        return $this->hasMany(JobAssessment::class);
    }

    /** @return HasMany<CoverLetter, $this> */
    public function coverLetters(): HasMany
    {
        return $this->hasMany(CoverLetter::class);
    }

    /** @return HasOne<JobAssessment, $this> */
    public function latestAssessment(): HasOne
    {
        return $this->hasOne(JobAssessment::class)->latestOfMany();
    }

    /**
     * The verdict that counts until a newer check has finished.
     *
     * @return HasOne<JobAssessment, $this>
     */
    public function latestVerdict(): HasOne
    {
        return $this->hasOne(JobAssessment::class)->ofMany(['id' => 'max'], self::finished(...));
    }

    /**
     * @param  Builder<JobAssessment>  $q
     * @return Builder<JobAssessment>
     */
    private static function finished(Builder $q): Builder
    {
        return $q->where('status', AssessmentStatus::Done);
    }

    /** @return HasMany<PracticeSet, $this> */
    public function practiceSets(): HasMany
    {
        return $this->hasMany(PracticeSet::class);
    }

    /** @return HasMany<PracticeItem, $this> */
    public function practiceItems(): HasMany
    {
        return $this->hasMany(PracticeItem::class);
    }

    /** @return HasMany<PracticeAttempt, $this> */
    public function practiceAttempts(): HasMany
    {
        return $this->hasMany(PracticeAttempt::class);
    }

    /** @return HasMany<MailMessage, $this> */
    public function mailMessages(): HasMany
    {
        return $this->hasMany(MailMessage::class);
    }

    /** @return HasMany<JobEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(JobEvent::class);
    }
}
