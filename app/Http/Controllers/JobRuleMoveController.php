<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\JobPosting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** The owner's answer to a stage rule: undo its move, or accept or turn down its suggestion. */
class JobRuleMoveController extends Controller
{
    public function undo(JobPosting $jobPosting): RedirectResponse
    {
        $undone = $jobPosting->undoRuleMove();
        Inertia::flash('toast', $undone
            ? ['type' => 'success', 'message' => __('Move undone. The rule will leave this job alone.')]
            : ['type' => 'error', 'message' => __('Not undone: the job has moved since.')]);

        return back();
    }

    public function accept(JobPosting $jobPosting): RedirectResponse
    {
        $stage = $jobPosting->suggested_stage;
        abort_if($stage === null, 422, 'This suggestion was already handled.');
        $jobPosting->moveTo($stage, $jobPosting->suggested_closed_reason);

        return back();
    }

    /** The rule does not suggest this again while the job stays in its stage. */
    public function dismiss(JobPosting $jobPosting): RedirectResponse
    {
        $dismissed = $jobPosting->dismissed_rules ?? [];
        if ($jobPosting->suggested_rule !== null) {
            $dismissed = array_values(array_unique([...$dismissed, $jobPosting->suggested_rule->value]));
        }
        $jobPosting->update([
            'suggested_stage' => null,
            'suggested_closed_reason' => null,
            'suggested_rule' => null,
            'dismissed_rules' => $dismissed,
        ]);

        return back();
    }
}
