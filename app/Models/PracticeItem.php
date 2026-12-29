<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One practice question for a job: what it tests (`skill`, the `requirement` or CV line it aims at), the points a
 * complete answer covers and an outline of a strong answer, with the job seeker's own facts left in [brackets].
 *
 * @property list<string> $points
 */
class PracticeItem extends Model
{
    #[\Override]
    protected $guarded = ['id'];

    /** Kinds of question that fit any profession; only their content changes from job to job. */
    public const TYPES = ['knowledge', 'situational', 'behavioural', 'cv', 'gap', 'case', 'explain'];

    public const DIFFICULTIES = ['easy', 'medium', 'hard'];

    #[\Override]
    protected function casts(): array
    {
        return ['points' => 'array'];
    }

    /** @return BelongsTo<PracticeSet, $this> */
    public function practiceSet(): BelongsTo
    {
        return $this->belongsTo(PracticeSet::class);
    }

    /** @return HasMany<PracticeAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(PracticeAttempt::class);
    }

    /** @return array<string, mixed> what the job page shows */
    public function toPage(): array
    {
        return $this->only(['id', 'skill', 'requirement', 'type', 'difficulty', 'question', 'why', 'points',
            'reference']);
    }
}
