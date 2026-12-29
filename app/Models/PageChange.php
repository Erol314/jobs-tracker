<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change Clippy made to the app's pages at the owner's request: styles, a script, or both. It is laid over the page
 * in the browser (resources/js/composables/usePageChanges.ts); the app's own files stay as they are.
 */
class PageChange extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['once' => 'boolean', 'overlay' => 'boolean', 'enabled' => 'boolean', 'ran_at' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * What the owner's pages apply on every visit, oldest first, so a later change wins.
     *
     * @return Builder<PageChange>
     */
    public static function applied(User $user): Builder
    {
        return self::where('user_id', $user->id)->where('enabled', true)->where('once', false)->orderBy('id');
    }
}
