<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A posting a board returned on an earlier run: skipped by the next runs until pruned. */
class SeenPosting extends Model
{
    #[\Override]
    public $timestamps = false;

    #[\Override]
    protected $guarded = ['id'];

    #[\Override]
    protected function casts(): array
    {
        return ['kept' => 'boolean', 'seen_at' => 'datetime'];
    }
}
