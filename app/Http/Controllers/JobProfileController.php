<?php

namespace App\Http\Controllers;

use App\Enums\HiringRoute;
use App\Http\Requests\JobProfileRequest;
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
                'active_cv' => $profile->activeCv?->only(['id', 'number', 'label']),
            ],
            'routes' => array_map(fn (HiringRoute $r) => $r->value, HiringRoute::cases()),
        ]);
    }

    public function update(JobProfileRequest $request): RedirectResponse
    {
        Profile::current()->update($request->profileData());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Job profile saved.')]);

        return to_route('job-profile.edit');
    }
}
