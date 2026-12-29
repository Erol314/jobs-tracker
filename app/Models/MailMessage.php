<?php

declare(strict_types=1);

namespace App\Models;

use App\Assessment\AiUse;
use App\Discovery\Boards;
use App\Enums\ClosedReason;
use App\Enums\MailStatus;
use App\Enums\ReplyCategory;
use App\Enums\Stage;
use App\Enums\Step;
use Database\Factories\MailMessageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A reply found in the mailbox: metadata, Gmail's preview and Claude's verdict. The body is never stored. */
class MailMessage extends Model
{
    /** @use HasFactory<MailMessageFactory> */
    use HasFactory;

    #[\Override]
    protected $guarded = ['id'];

    #[\Override]
    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'status' => MailStatus::class,
            'category' => ReplyCategory::class,
            'suggested_stage' => Stage::class,
            'suggested_closed_reason' => ClosedReason::class,
            'suggested_step' => Step::class,
            'suggestion_handled_at' => 'datetime',
            'run_requested_at' => 'datetime',
        ];
    }

    /**
     * Replies the owner has to act on: a stage change to accept or dismiss, or one waiting for Claude Code to sort.
     * Queued replies are left out: the queue sorts them on its own.
     *
     * @return Builder<self>
     */
    public static function needingOwner(): Builder
    {
        return self::query()->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->whereNotNull('suggested_stage')->whereNull('suggestion_handled_at'))
            ->orWhere('status', MailStatus::Waiting));
    }

    /** @return BelongsTo<JobPosting, $this> */
    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }

    public function hasPendingSuggestion(): bool
    {
        return $this->suggested_stage !== null && $this->suggestion_handled_at === null;
    }

    /**
     * What the Replies page and the job page show of a reply.
     *
     * @param  bool|null  $paused  whether AI use is paused, for a caller that shows many replies
     * @return array<string, mixed>
     */
    public function toRow(?MailAccount $account, ?bool $paused = null): array
    {
        $job = $this->jobPosting;
        $board = $job === null ? null : (Boards::all()[$job->source] ?? null);

        return [
            'id' => $this->id,
            'from' => $this->from_name ?? $this->from_email,
            'subject' => $this->subject,
            'snippet' => $this->snippet,
            'received_at' => $this->received_at->toIso8601String(),
            'category' => $this->category?->label(),
            'category_key' => $this->category?->value,
            'summary' => $this->summary,
            'job' => $job === null ? null : [
                'id' => $job->id,
                'title' => $job->title,
                'company' => $job->company?->name,
                'stage' => $job->stage->value,
                'source' => $job->source,
                'source_name' => $board?->name() ?? 'added by hand',
            ],
            'suggested_stage' => $this->hasPendingSuggestion() ? $this->suggested_stage?->value : null,
            'suggested_closed_reason' => $this->hasPendingSuggestion() ? $this->suggested_closed_reason?->value : null,
            'suggested_step' => $this->hasPendingSuggestion() ? $this->suggested_step?->value : null,
            'web_url' => $account?->provider === $this->provider ? $account->provider()->webUrl($account, $this->provider_message_id) : null,
            'provider_label' => $account?->provider()->label(),
            'error' => $this->error,
            'waiting' => in_array($this->status, [MailStatus::Waiting, MailStatus::Queued], true),
            'running' => ($this->status === MailStatus::Queued || ($this->status === MailStatus::Waiting
                && $this->run_requested_at !== null
                && $this->updated_at?->gt(now()->subMinutes(JobAssessment::RUN_MINUTES))))
                && ! ($paused ?? AiUse::paused()), // held for the resume, not under way
        ];
    }
}
