<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One row of the usage ledger: what a call to Claude was for, and the tokens and dollars it took. */
class AiCall extends Model
{
    public const UPDATED_AT = null;

    #[\Override]
    protected $guarded = ['id'];

    #[\Override]
    protected function casts(): array
    {
        return [
            'action' => AiAction::class,
            'cost_usd' => 'float',
        ];
    }

    /** @return BelongsTo<JobPosting, $this> */
    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }
}
