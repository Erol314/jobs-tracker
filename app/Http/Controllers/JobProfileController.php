<?php

namespace App\Http\Controllers;

use App\Discovery\LocationRule;
use App\Enums\HiringRoute;
use App\Http\Requests\JobProfileRequest;
use App\Models\AppSetting;
use App\Models\Profile;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class JobProfileController extends Controller
{
    public function edit(): Response
    {
        $profile = Profile::current();

        return Inertia::render('JobProfile/Edit', [
            'profile' => [
                ...$profile->makeHidden('cv_text')->toArray(),
                'active_cv' => $profile->activeCv?->only(['id', 'number', 'label', 'skills', 'details']),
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
}
