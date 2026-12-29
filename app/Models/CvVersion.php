<?php

declare(strict_types=1);

namespace App\Models;

use App\Cv\CvExtraction;
use App\Cv\KeywordSuggestions;
use App\Enums\AssessmentMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * One saved version of the CV. Its text is what Claude reads; the uploaded file, if any, is kept as sent.
 * The profile points at the active version and keeps a copy of its text in cv_text for the prompt.
 *
 * @phpstan-import-type CvDetails from CvExtraction
 * @phpstan-import-type Suggestions from KeywordSuggestions
 *
 * @property CvDetails|null $details written only through CvExtraction::normalize() and withSkills()
 * @property Suggestions|null $keyword_suggestions written only through KeywordSuggestions::normalize()
 * @property list<string>|null $skills the names, in the owner's order
 */
class CvVersion extends Model
{
    /** Reading a CV takes less than this; after that, the attempt has failed. */
    public const READ_MINUTES = 5;

    #[\Override]
    protected $guarded = ['id'];

    #[\Override]
    protected function casts(): array
    {
        return ['skills' => 'array', 'details' => 'array', 'keyword_suggestions' => 'array'];
    }

    /** @return HasMany<JobEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(JobEvent::class);
    }

    /** Claude is asked to read it: pages show that from now on, and no longer what went wrong before. */
    public function startReading(): void
    {
        $this->read_error = null;
        $this->touch();
    }

    /**
     * Why Claude has not read this CV yet, or null once it has.
     *
     * @return array{state: 'claude_code'|'no_key'|'failed'|'reading'|'unread', error: string|null}|null
     */
    public function unread(): ?array
    {
        if ($this->details !== null || filled($this->skills)) {
            return null;
        }
        $settings = AppSetting::current();

        return [
            'state' => match (true) {
                $settings->assessment_mode === AssessmentMode::ClaudeCode => 'claude_code',
                blank($settings->claude_api_key) => 'no_key',
                $this->read_error !== null => 'failed',
                $this->updated_at !== null && $this->updated_at->gt(now()->subMinutes(self::READ_MINUTES)) => 'reading',
                default => 'unread',
            },
            'error' => $this->read_error,
        ];
    }

    /** How the page can show the uploaded file: 'pdf' (browser viewer), 'docx' (docx-preview), or null (text only). */
    public function previewKind(): ?string
    {
        if (blank($this->file_path)) {
            return null;
        }
        $ext = strtolower(pathinfo($this->original_name ?? $this->file_path, PATHINFO_EXTENSION));

        return in_array($ext, ['pdf', 'docx'], true) ? $ext : null;
    }

    public static function nextNumber(): int
    {
        return (self::query()->latest('number')->first()->number ?? 0) + 1;
    }

    public function isActive(): bool
    {
        return Profile::current()->active_cv_version_id === $this->id;
    }

    public function activate(): void
    {
        Profile::current()->update(['active_cv_version_id' => $this->id, 'cv_text' => $this->text]);
    }

    /** Keeps the profile's copy of the text in step after the text of the active version was corrected. */
    #[\Override]
    protected static function booted(): void
    {
        static::updated(function (self $v) {
            if ($v->wasChanged('text') && $v->isActive()) {
                Profile::current()->update(['cv_text' => $v->text]);
            }
        });

        static::deleted(function (self $v) {
            if (filled($v->file_path)) {
                Storage::disk('local')->delete($v->file_path);
            }
        });
    }
}
