<?php

namespace App\Models;

use App\Enums\ClosedReason;
use App\Enums\EventType;
use App\Enums\SkipReason;
use App\Enums\Stage;
use App\Enums\Step;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property list<string>|null $allowed_countries
 * @property-read int|null $replies_waiting from withCount on the board
 * @property-read int|null $replies_to_review from withCount on the board
 */
class JobPosting extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['stage' => 'inbox', 'source' => 'manual'];

    protected function casts(): array
    {
        return [
            'stage' => Stage::class,
            'step' => Step::class,
            'closed_reason' => ClosedReason::class,
            'skip_reason' => SkipReason::class,
            'posted_at' => 'datetime',
            'overridden_at' => 'datetime',
            'stage_changed_at' => 'datetime',
            'posting_closed_at' => 'datetime',
            'also_seen' => 'array',
            'allowed_countries' => 'array',
        ];
    }

    /** A step that belongs to another stage is dropped: moving on starts the new stage without one. */
    public function moveTo(Stage $stage, ?ClosedReason $reason = null, ?Step $step = null): void
    {
        $from = $this->stage;
        $this->update([
            'stage' => $stage,
            'step' => $step?->stage() === $stage ? $step : null,
            'closed_reason' => $stage === Stage::Closed ? $reason : null,
            'stage_changed_at' => now(),
        ]);
        $this->events()->create([
            'type' => EventType::StageChanged,
            'body' => "{$from->value} → {$stage->value}",
            'occurred_at' => now(),
        ]);
    }

    /** Sets the step inside the current stage; null clears it. */
    public function moveToStep(?Step $step): void
    {
        if ($step === $this->step) {
            return;
        }
        $this->update(['step' => $step]);
        $this->events()->create([
            'type' => EventType::StepChanged,
            'body' => $step === null ? "{$this->stage->value}: no step" : "{$this->stage->value}: {$step->value}",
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

    /** @return HasOne<JobAssessment, $this> */
    public function latestAssessment(): HasOne
    {
        return $this->hasOne(JobAssessment::class)->latestOfMany();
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
