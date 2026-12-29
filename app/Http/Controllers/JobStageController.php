<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ClosedReason;
use App\Enums\Stage;
use App\Models\JobPosting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class JobStageController extends Controller
{
    public function update(Request $request, JobPosting $jobPosting): RedirectResponse
    {
        $request->validate([
            'stage' => ['required', Rule::enum(Stage::class)],
            'closed_reason' => ['required_if:stage,closed', 'nullable', Rule::enum(ClosedReason::class)],
        ]);

        $stage = $request->enum('stage', Stage::class) ?? abort(422);
        if ($jobPosting->skip_reason !== null && $stage !== Stage::Closed) {
            // Moving an auto-skipped job onward means the owner disagrees with the skip: never auto-skip it again.
            $jobPosting->update(['skip_reason' => null, 'overridden_at' => now()]);
        }
        $jobPosting->moveTo($stage, $request->enum('closed_reason', ClosedReason::class));

        return back();
    }
}
