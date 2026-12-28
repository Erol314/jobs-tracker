<?php

namespace App\Http\Controllers;

use App\CoverLetter\CoverLetters;
use App\Enums\AssessmentStatus;
use App\Models\CoverLetter;
use App\Models\JobPosting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CoverLetterController extends Controller
{
    /** Ask Claude for a new letter for this job. */
    public function store(Request $request, JobPosting $jobPosting): RedirectResponse
    {
        $wishes = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
            'language' => ['nullable', 'string', 'max:40'],
            'length' => ['required', Rule::in(CoverLetter::LENGTHS)],
        ]);

        $blocker = CoverLetters::blocker();
        if ($blocker !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $blocker]);

            return back();
        }
        CoverLetters::request($jobPosting, $wishes);

        return back();
    }

    /** Save the owner's edits to the letter. */
    public function update(Request $request, CoverLetter $coverLetter): RedirectResponse
    {
        abort_unless($coverLetter->status === AssessmentStatus::Done, 422);
        $coverLetter->update($request->validate(['text' => ['required', 'string', 'max:20000']]));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Letter saved.')]);

        return back();
    }
}
