<?php

namespace App\Http\Controllers;

use App\Assessment\Assessments;
use App\Enums\AssessmentStatus;
use App\Models\AppSetting;
use App\Models\JobPosting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class JobRecheckController extends Controller
{
    /** A new check of the job. In agent CLI mode, Claude Code starts on it at once. */
    public function store(Request $request, JobPosting $jobPosting): RedirectResponse
    {
        $choice = $request->validate(['model' => ['required', 'in:default,recheck']])['model'];
        $settings = AppSetting::current();
        $model = $choice === 'recheck' ? $settings->effectiveRecheckModel() : $settings->effectiveDefaultModel();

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
