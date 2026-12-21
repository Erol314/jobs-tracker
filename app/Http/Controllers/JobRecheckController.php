<?php

namespace App\Http\Controllers;

use App\Assessment\Assessments;
use App\Models\AppSetting;
use App\Models\JobPosting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class JobRecheckController extends Controller
{
    public function store(Request $request, JobPosting $jobPosting): RedirectResponse
    {
        $choice = $request->validate(['model' => ['required', 'in:default,recheck']])['model'];
        $settings = AppSetting::current();

        Assessments::queue($jobPosting, $choice === 'recheck' ? $settings->recheck_model : $settings->default_model);

        return back();
    }
}
