<?php

namespace App\Models;

use App\Enums\ClosedReason;
use App\Enums\MailStatus;
use App\Enums\ReplyCategory;
use App\Enums\Stage;
use Database\Factories\MailMessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A reply found in Gmail: metadata, Gmail's preview and Claude's verdict. The body is never stored. */
class MailMessage extends Model
{
    /** @use HasFactory<MailMessageFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'status' => MailStatus::class,
            'category' => ReplyCategory::class,
            'suggested_stage' => Stage::class,
            'suggested_closed_reason' => ClosedReason::class,
            'suggestion_handled_at' => 'datetime',
        ];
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

    public function gmailUrl(string $accountEmail): string
    {
        return 'https://mail.google.com/mail/?authuser='.rawurlencode($accountEmail).'#all/'.$this->gmail_message_id;
    }
}
