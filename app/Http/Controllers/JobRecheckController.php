<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Assessment\Assessments;
use App\Enums\AssessmentStatus;
use App\Models\AppSetting;
use App\Models\JobPosting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class JobRecheckController extends Controller
{
    /** A new check of the job. In Claude Code mode, Claude Code starts on it at once. */
    public function store(Request $request, JobPosting $jobPosting): RedirectResponse
    {
        $request->validate(['model' => ['required', 'in:default,recheck']]);
        $choice = $request->string('model')->value();
        $settings = AppSetting::current();
        $model = $choice === 'recheck' ? $settings->recheck_model : $settings->default_model;

        $assessment = Assessments::queue($jobPosting, $model);
        if ($assessment->status === AssessmentStatus::Waiting) {
            Assessments::runInClaudeCode([$assessment->id], $model);
        }

        return back();
    }

    /** Claude Code mode: check the job now, instead of waiting for the owner to run the command. */
    public function now(JobPosting $jobPosting): RedirectResponse
    {
        $assessment = $jobPosting->assessments()->where('status', AssessmentStatus::Waiting)->latest('id')->first()
            ?? Assessments::queue($jobPosting);
        if ($assessment->status === AssessmentStatus::Waiting) {
            Assessments::runInClaudeCode([$assessment->id]);
        }

        return back();
    }
}
