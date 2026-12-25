<?php

namespace App\Http\Controllers;

use App\Enums\Step;
use App\Models\JobPosting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class JobStepController extends Controller
{
    public function update(Request $request, JobPosting $jobPosting): RedirectResponse
    {
        $steps = array_map(fn (Step $s) => $s->value, $jobPosting->stage->steps());
        $data = $request->validate(['step' => ['present', 'nullable', Rule::in($steps)]]);

        $jobPosting->moveToStep(Step::tryFrom($data['step'] ?? ''));

        return back();
    }
}
