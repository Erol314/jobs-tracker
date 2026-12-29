<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AssessmentStatus;
use App\Models\JobPosting;
use App\Models\PracticeAttempt;
use App\Models\PracticeItem;
use App\Practice\Grading;
use App\Practice\Questions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PracticeController extends Controller
{
    /** Ask Claude for interview practice questions for this job (more of them, when it already has some). */
    public function store(Request $request, JobPosting $jobPosting): RedirectResponse
    {
        $request->validate(['focus' => ['nullable', 'string', 'max:500']]);

        $blocker = Questions::blocker();
        if ($blocker !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $blocker]);

            return back();
        }
        Questions::request($jobPosting, $request->filled('focus') ? $request->string('focus')->value() : null);

        return back();
    }

    /** Save an answer to a practice question: graded at once in API mode, kept for "Grade" in Claude Code mode. */
    public function answer(Request $request, PracticeItem $practiceItem): RedirectResponse
    {
        $request->validate(['answer' => ['required', 'string', 'max:6000']]);

        $blocker = Questions::blocker();
        if ($blocker !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $blocker]);

            return back();
        }
        Grading::answer($practiceItem, $request->string('answer')->trim()->value());

        return back();
    }

    /** The owner disagrees with a grade: grade the answer again with their note. */
    public function dispute(Request $request, PracticeAttempt $practiceAttempt): RedirectResponse
    {
        abort_unless($practiceAttempt->status === AssessmentStatus::Done, 422);
        $request->validate(['note' => ['required', 'string', 'max:1000']]);

        $blocker = Questions::blocker();
        if ($blocker !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $blocker]);

            return back();
        }
        Grading::dispute($practiceAttempt, $request->string('note')->trim()->value());

        return back();
    }

    /** Grade every answer of this job that is not graded yet. */
    public function grade(JobPosting $jobPosting): RedirectResponse
    {
        $blocker = Questions::blocker();
        if ($blocker !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $blocker]);

            return back();
        }
        Grading::gradeWaiting($jobPosting);

        return back();
    }
}
