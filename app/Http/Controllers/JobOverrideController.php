<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Assessment\Assessments;
use App\Models\JobPosting;
use App\Models\Profile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class JobOverrideController extends Controller
{
    /** The user disagrees with a skip: back to the Inbox, and never auto-skipped again. */
    public function store(Request $request, JobPosting $jobPosting): RedirectResponse
    {
        $request->validate(['record_company_fact' => ['boolean']]);

        $jobPosting->update(['skip_reason' => null, 'overridden_at' => now()]);
        if (! $jobPosting->assessments()->exists()) {
            Assessments::queue($jobPosting); // skipped before any check (keyword, company fact)
        }

        $country = Profile::current()->residence_country;
        if ($request->boolean('record_company_fact') && $jobPosting->company !== null && filled($country)) {
            $jobPosting->company->hiringFacts()->create([
                'country' => $country,
                'can_hire' => true,
                'evidence' => 'Marked as able to hire you, from job "'.$jobPosting->title.'"',
                'job_posting_id' => $jobPosting->id,
                'source' => 'user',
                'learned_at' => now(),
            ]);
        }

        return back();
    }
}
