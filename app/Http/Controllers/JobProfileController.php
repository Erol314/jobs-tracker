<?php

namespace App\Http\Controllers;

use App\Discovery\LocationRule;
use App\Enums\AssessmentMode;
use App\Enums\HiringRoute;
use App\Http\Requests\JobProfileRequest;
use App\Jobs\SuggestKeywords;
use App\Models\AppSetting;
use App\Models\Profile;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class JobProfileController extends Controller
{
    public function edit(): Response
    {
        $profile = Profile::current();

        return Inertia::render('JobProfile/Edit', [
            'profile' => [
                ...$profile->makeHidden('cv_text')->toArray(),
                'active_cv' => $profile->activeCv?->only(['id', 'number', 'label', 'skills', 'details', 'keyword_suggestions']),
            ],
            'assessmentMode' => AppSetting::current()->assessment_mode->value,
            'routes' => array_map(fn (HiringRoute $r) => $r->value, HiringRoute::cases()),
        ]);
    }

    public function update(JobProfileRequest $request, LocationRule $locationRule): RedirectResponse
    {
        Profile::current()->update($request->profileData());
        $moved = $locationRule->apply();
        $message = __('Job profile saved.');
        if ($moved['skipped'] || $moved['restored']) {
            $message .= ' '.__(':s job(s) auto-skipped and :r brought back by their location requirements.', ['s' => $moved['skipped'], 'r' => $moved['restored']]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('job-profile.edit');
    }

    /**
     * Asks for new keyword suggestions from the active CV. With the API, AI answers now (a few seconds); in agent CLI
     * mode the old ones are cleared, and the next job check (or extract-cv) writes new ones.
     */
    public function suggestKeywords(): RedirectResponse
    {
        $cv = Profile::current()->activeCv;
        if (! $cv || $cv->details === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('AI has to read your CV first.')]);

            return to_route('job-profile.edit');
        }

        if (SuggestKeywords::apiAvailable()) {
            try {
                // Run here, not through the queue: the owner is waiting for the answer.
                app()->call([new SuggestKeywords($cv->id), 'handle']);
                Inertia::flash('toast', ['type' => 'success', 'message' => __('New keyword suggestions from AI.')]);
            } catch (Throwable $e) {
                report($e);
                $msg = __('AI could not suggest keywords: :error', ['error' => $e->getMessage()]);
                Inertia::flash('toast', ['type' => 'error', 'message' => $msg]);
            }
        } elseif (AppSetting::current()->assessment_mode === AssessmentMode::Api) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Configure an AI provider in Settings first.'),
            ]);
        } else {
            $cv->update(['keyword_suggestions' => null]);
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => __('AI will suggest keywords at the next job check.'),
            ]);
        }

        return to_route('job-profile.edit');
    }
}
