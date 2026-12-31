<?php

declare(strict_types=1);

namespace App\Models;

use App\Assessment\AiUse;
use App\Assessment\Verdict\Verdict;
use App\Enums\AssessmentStatus;
use App\Enums\Eligibility;
use App\Location\LocationResult;
use App\Support\LooseJson;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, mixed>|null $data the assessment as AssessmentSchema describes it
 * @property-read JobPosting $jobPosting never null: job_posting_id is NOT NULL and deleting the job deletes this row
 */
class JobAssessment extends Model
{
    /** A run without a sign of life (updated_at) for longer than this has ended or crashed. */
    public const RUN_MINUTES = 30;

    #[\Override]
    protected $guarded = ['id'];

    /** @var array{0: mixed, 1: Verdict|null, 2: LocationResult|null}|null the stored JSON and what it was read into */
    private ?array $read = null;

    /**
     * Claude's assessment as typed objects, or null while the check has no answer. A verdict stored before today's
     * schema is read with today's defaults for what it lacks.
     */
    public function verdict(): ?Verdict
    {
        return $this->readData()[1];
    }

    /** What the app's location rule decided when the verdict was stored or last re-checked (LocationRule). */
    public function locationResult(): ?LocationResult
    {
        return $this->readData()[2];
    }

    /** @return array{0: mixed, 1: Verdict|null, 2: LocationResult|null} */
    private function readData(): array
    {
        $raw = $this->getAttributes()['data'] ?? null;
        if ($this->read === null || $this->read[0] !== $raw) {
            $data = $this->data;
            $label = "Stored assessment {$this->id}";
            $location = $data['location'] ?? null;
            $this->read = [
                $raw,
                $data === null ? null : Verdict::fromAnswer($data, $label),
                is_array($location) ? LooseJson::map(LocationResult::class, $location, "{$label}: location") : null,
            ];
        }

        return $this->read;
    }

    #[\Override]
    protected function casts(): array
    {
        return [
            'status' => AssessmentStatus::class,
            'eligibility' => Eligibility::class,
            'data' => 'array',
            'called_at' => 'datetime',
            'in_batch' => 'boolean',
            'run_requested_at' => 'datetime',
        ];
    }

    /**
     * A Claude Code run was asked for this check and may still be going (runs time out well within this window).
     *
     * @param  bool|null  $paused  whether AI use is paused, for a caller that asks about many
     */
    public function isRunning(?bool $paused = null): bool
    {
        return $this->status === AssessmentStatus::Waiting
            && $this->run_requested_at !== null
            && (bool) $this->updated_at?->gt(now()->subMinutes(self::RUN_MINUTES))
            && ! ($paused ?? AiUse::paused()); // held for the resume, not under way
    }

    /** @return BelongsTo<JobPosting, $this> */
    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }
}
