<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Assessment\ClaudeError;
use App\Assessment\EmploymentType;
use App\Assessment\LanguageLevel;
use App\Assessment\Seniority;
use App\Discovery\LocationRule;
use App\Enums\AssessmentMode;
use App\Enums\HiringRoute;
use App\Http\Requests\JobProfileRequest;
use App\Jobs\SuggestKeywords;
use App\Location\LocationRules;
use App\Models\AppSetting;
use App\Models\Company;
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
                'location_rules' => LocationRules::of($profile)->rows(), // every row, defaults filled in
                'active_cv' => $profile->activeCv === null ? null : [
                    ...$profile->activeCv->only(['id', 'number', 'label', 'skills', 'details', 'keyword_suggestions']),
                    'unread' => $profile->activeCv->unread(),
                ],
            ],
            'assessmentMode' => AppSetting::current()->assessment_mode->value,
            'routes' => array_map(fn (HiringRoute $r) => $r->value, HiringRoute::cases()),
            'seniorities' => array_map(fn (Seniority $s) => ['value' => $s->value, 'label' => ucfirst($s->label())],
                Seniority::cases()),
            'languageLevels' => array_column(LanguageLevel::cases(), 'value'),
            'employmentTypes' => array_map(
                fn (EmploymentType $t) => ['value' => $t->value, 'label' => ucfirst($t->label())],
                EmploymentType::cases(),
            ),
            'blockedCompanies' => Company::whereNotNull('blocked_at')->orderBy('name')
                ->get(['id', 'name', 'block_note', 'blocked_at']),
        ]);
    }

    public function update(JobProfileRequest $request, LocationRule $locationRule): RedirectResponse
    {
        Profile::current()->update($request->profileData());
        $moved = $locationRule->apply();
        $message = __('Job profile saved.');
        if ($moved['skipped'] > 0 || $moved['restored'] > 0) {
            $message .= ' '.__('By their location requirements, :s :jobs skipped and :r brought back.', [
                's' => $moved['skipped'], 'jobs' => $moved['skipped'] === 1 ? 'job was' : 'jobs were',
                'r' => $moved['restored'],
            ]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('job-profile.edit');
    }

    /**
     * Asks for new keyword suggestions from the active CV. With the API Claude answers now (a few seconds); in Claude
     * Code mode the old ones are cleared, and the next job check (or extract-cv) writes new ones.
     */
    public function suggestKeywords(): RedirectResponse
    {
        $cv = Profile::current()->activeCv;
        if ($cv === null || $cv->details === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Claude has to read your CV first.')]);

            return to_route('job-profile.edit');
        }

        if (SuggestKeywords::apiAvailable()) {
            try {
                // Run here, not through the queue: the owner is waiting for the answer.
                app()->call([new SuggestKeywords($cv->id), 'handle']);
                Inertia::flash('toast', ['type' => 'success', 'message' => __('New keyword suggestions from Claude.')]);
            } catch (Throwable $e) {
                report($e);
                $message = __('Claude could not suggest keywords: :error', ['error' => ClaudeError::explain($e)]);
                Inertia::flash('toast', ['type' => 'error', 'message' => $message]);
            }
        } elseif (AppSetting::current()->assessment_mode === AssessmentMode::Api) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Add a Claude API key in Settings first.')]);
        } else {
            $cv->update(['keyword_suggestions' => null]);
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Claude Code will suggest keywords at the next job check.')]);
        }

        return to_route('job-profile.edit');
    }
}
