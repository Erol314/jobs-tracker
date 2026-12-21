<?php

namespace App\Assessment;

use App\Enums\AssessmentStatus;
use App\Jobs\AssessJobPosting;
use App\Models\AppSetting;
use App\Models\JobAssessment;
use App\Models\JobPosting;

class Assessments
{
    public static function queue(JobPosting $job, ?string $model = null): JobAssessment
    {
        $assessment = $job->assessments()->create([
            'model' => $model ?? AppSetting::current()->default_model,
            'status' => AssessmentStatus::Queued,
        ]);
        AssessJobPosting::dispatch($assessment->id);

        return $assessment;
    }
}
