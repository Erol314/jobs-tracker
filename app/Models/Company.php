<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Company extends Model
{
    #[\Override]
    protected $guarded = ['id'];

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
