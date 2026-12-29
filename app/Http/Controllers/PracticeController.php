<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\JobPosting;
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
}
