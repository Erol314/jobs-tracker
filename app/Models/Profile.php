<?php

declare(strict_types=1);

namespace App\Models;

use App\Location\Regions;
use DateTimeZone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The install's single job-search profile (one user per install).
 *
 * @property list<string>|null $citizenships
 * @property list<array{route: string, notes?: string|null}>|null $hiring_routes
 * @property list<string>|null $relocation_countries
 * @property list<string>|null $work_modes
 * @property list<array{name: string, country: string, lat: float, lng: float, radius_km: int}>|null $places
 * @property list<string>|null $target_regions
 * @property list<string>|null $priority_countries
 * @property list<string>|null $languages
 * @property list<string>|null $must_have_keywords
 * @property list<string>|null $must_not_keywords
 */
class Profile extends Model
{
    #[\Override]
    protected $guarded = ['id'];

    private const LISTS = ['citizenships', 'hiring_routes', 'relocation_countries', 'work_modes', 'places',
        'target_regions', 'priority_countries', 'languages', 'must_have_keywords', 'must_not_keywords'];

    public const DEFAULT_RADIUS_KM = 30;

    #[\Override]
    protected function casts(): array
    {
        return [
            'citizenships' => 'array',
            'hiring_routes' => 'array',
            'relocation_countries' => 'array',
            'work_modes' => 'array',
            'places' => 'array',
            'target_regions' => 'array',
            'priority_countries' => 'array',
            'languages' => 'array',
            'must_have_keywords' => 'array',
            'must_not_keywords' => 'array',
            'has_eu_work_authorization' => 'boolean',
            'needs_visa_sponsorship' => 'boolean',
            'min_salary' => 'integer',
            'tz_window_hours' => 'integer',
        ];
    }

    public static function current(): self
    {
        return self::first() ?? self::create(array_fill_keys(self::LISTS, []));
    }

    /** @return BelongsTo<CvVersion, $this> */
    public function activeCv(): BelongsTo
    {
        return $this->belongsTo(CvVersion::class, 'active_cv_version_id');
    }

    /** @return list<string> ISO codes the owner can work from: where they live, and where they would relocate. */
    public function workCountries(): array
    {
        $countries = [$this->residence_country, ...($this->relocation_countries ?? [])];

        return array_values(array_unique(array_filter($countries, filled(...))));
    }

    /**
     * ISO codes of the countries a remote job may be limited to and still be worth a check: where the owner lives or
     * would relocate, and the target regions (where a contractor or employer-of-record route may open the door).
     *
     * @return list<string>
     */
    public function remoteCountries(): array
    {
        return array_values(array_unique([...$this->workCountries(), ...Regions::expand($this->target_regions ?? [])]));
    }

    /** @return array{name: string, country: string, lat: float, lng: float, radius_km: int}|null where the owner lives */
    public function homePlace(): ?array
    {
        return $this->places[0] ?? null;
    }

    /**
     * The UTC offsets the owner can work in: the window's centre timezone (or their own) plus or minus the hours.
     *
     * @return array{0: float, 1: float}|null
     */
    public function timezoneWindow(): ?array
    {
        $center = filled($this->tz_window_center) ? $this->tz_window_center : $this->timezone;
        if ($this->tz_window_hours === null || blank($center)) {
            return null;
        }
        $offset = (new DateTimeZone($center))->getOffset(now()) / 3600;

        return [$offset - $this->tz_window_hours, $offset + $this->tz_window_hours];
    }

    /**
     * Everything a verdict depends on (what PromptBuilder and LocationCheck read): another value means that jobs
     * checked before may be judged differently now.
     */
    public function verdictHash(): string
    {
        return md5((string) json_encode([...$this->only([
            'cv_text', 'residence_country', 'citizenships', 'timezone', 'hiring_routes', 'has_eu_work_authorization',
            'needs_visa_sponsorship', 'relocation_countries', 'work_modes', 'places', 'target_regions',
            'priority_countries', 'tz_window_center', 'tz_window_hours', 'languages', 'target_roles', 'seniority',
            'min_salary', 'salary_currency', 'must_have_keywords', 'must_not_keywords', 'dealbreakers',
        ]), 'cv_details' => $this->activeCv?->details]));
    }

    public function isComplete(): bool
    {
        return filled($this->residence_country) && filled($this->cv_text);
    }
}
