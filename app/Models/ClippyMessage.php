<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the owner's chat with Clippy: what they wrote, or Clippy's answer and how far it is.
 *
 * @property-read User $user never null: user_id is NOT NULL and deleting the user deletes this row
 */
class ClippyMessage extends Model
{
    public const USER = 'user';

    public const ASSISTANT = 'assistant';

    public const PENDING = 'pending';

    public const ANSWERING = 'answering';

    public const DONE = 'done';

    public const FAILED = 'failed';

    /** An answer that takes longer than this was lost with its worker; the owner may ask again. */
    private const STALE_MINUTES = 15;

    protected $guarded = ['id'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOpen(): bool
    {
        return $this->isUnfinished() && (bool) $this->created_at?->gt(now()->subMinutes(self::STALE_MINUTES));
    }

    /** Never finished, and nobody is working on it any more. */
    public function isLost(): bool
    {
        return $this->isUnfinished() && ! $this->isOpen();
    }

    private function isUnfinished(): bool
    {
        return in_array($this->status, [self::PENDING, self::ANSWERING], true);
    }
}
