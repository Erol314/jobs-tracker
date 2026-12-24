<?php

namespace App\Models;

use App\Enums\ClosedReason;
use App\Enums\EventType;
use App\Enums\SkipReason;
use App\Enums\Stage;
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

    public function moveTo(Stage $stage, ?ClosedReason $reason = null): void
    {
        $from = $this->stage;
        $this->update([
            'stage' => $stage,
            'closed_reason' => $stage === Stage::Closed ? $reason : null,
            'stage_changed_at' => now(),
        ]);
        $this->events()->create([
            'type' => EventType::StageChanged,
            'body' => "{$from->value} → {$stage->value}",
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
