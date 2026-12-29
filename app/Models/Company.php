<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AssessmentStatus;
use App\Enums\SkipReason;
use App\Enums\Stage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $name
 * @property string $normalized_name
 * @property Carbon|null $blocked_at
 * @property string|null $block_note
 */
class Company extends Model
{
    #[\Override]
    protected $guarded = ['id'];

    #[\Override]
    protected function casts(): array
    {
        return ['blocked_at' => 'datetime'];
    }

    /**
     * Normalized names of the companies the owner blocked, as keys: discovery drops their postings unstored.
     *
     * @return array<string, true>
     */
    public static function blockedNames(): array
    {
        $blocked = [];
        foreach (self::whereNotNull('blocked_at')->orderBy('normalized_name')->get(['normalized_name']) as $company) {
            $blocked[$company->normalized_name] = true;
        }

        return $blocked;
    }

    /** @param  array<string, true>  $blocked  from blockedNames() */
    public static function isBlockedName(?string $name, array $blocked): bool
    {
        return filled($name) && isset($blocked[Str::slug(trim($name))]);
    }

    /**
     * Never process this company's jobs again. Its jobs still in the Inbox are skipped and their checks that have
     * not started are dropped; jobs the owner moved on stay as they are. Its company boards stop being read.
     *
     * @return array{skipped: int, boards: int}
     */
    public function block(?string $note = null): array
    {
        $this->update(['blocked_at' => now(), 'block_note' => filled($note) ? $note : null]);

        $inbox = $this->jobPostings()->where('stage', Stage::Inbox)->pluck('id');
        JobAssessment::whereIn('job_posting_id', $inbox)
            ->whereIn('status', [AssessmentStatus::Queued, AssessmentStatus::Waiting])->delete();
        $skipped = JobPosting::whereIn('id', $inbox)->update(['skip_reason' => SkipReason::BlockedCompany]);

        $boards = AtsCompany::where('enabled', true)->get(['id', 'name'])
            ->filter(fn (AtsCompany $a) => Str::slug($a->name) === $this->normalized_name)->pluck('id');
        AtsCompany::whereIn('id', $boards)->update(['enabled' => false]);

        return ['skipped' => $skipped, 'boards' => $boards->count()];
    }

    /** New postings come in again; jobs skipped while it was blocked stay skipped until the owner moves them back. */
    public function unblock(): void
    {
        $this->update(['blocked_at' => null, 'block_note' => null]);
    }

    public static function findOrCreateByName(string $name): self
    {
        $name = trim($name);

        return self::firstOrCreate(['normalized_name' => Str::slug($name)], ['name' => $name]);
    }

    /** @return HasMany<CompanyHiringFact, $this> */
    public function hiringFacts(): HasMany
    {
        return $this->hasMany(CompanyHiringFact::class);
    }

    /** @return HasMany<JobPosting, $this> */
    public function jobPostings(): HasMany
    {
        return $this->hasMany(JobPosting::class);
    }
}
