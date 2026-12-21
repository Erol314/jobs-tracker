<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The install's single job-search profile (one user per install). */
class Profile extends Model
{
    protected $guarded = ['id'];

    private const LISTS = ['citizenships', 'hiring_routes', 'relocation_countries', 'work_modes', 'onsite_cities',
        'languages', 'must_have_keywords', 'must_not_keywords'];

    protected function casts(): array
    {
        return array_fill_keys(self::LISTS, 'array') + [
            'has_eu_work_authorization' => 'boolean',
            'needs_visa_sponsorship' => 'boolean',
            'min_salary' => 'integer',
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

    public function isComplete(): bool
    {
        return filled($this->residence_country) && filled($this->cv_text);
    }
}
