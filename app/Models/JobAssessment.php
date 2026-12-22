<?php

namespace App\Models;

use App\Enums\AssessmentStatus;
use App\Enums\Eligibility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobAssessment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => AssessmentStatus::class,
            'eligibility' => Eligibility::class,
            'data' => 'array',
            'called_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<JobPosting, $this> */
    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }
}
