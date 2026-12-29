<?php

declare(strict_types=1);

use App\Assessment\AssessmentRecorder;
use App\Assessment\Assessments;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Mcp\Servers\JobsTrackerServer;
use App\Mcp\Tools\GetAssessmentInstructions;
use App\Models\AppSetting;
use App\Models\CvVersion;
use App\Models\JobPosting;
use App\Models\Profile;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Profile::current()->update(['residence_country' => 'RS', 'citizenships' => ['RS'], 'cv_text' => 'PHP developer']);
});

it('changes with the CV, the CV details and anything Claude is told about the owner', function () {
    $profile = Profile::current();
    $hash = fn () => Profile::current()->verdictHash();
    $before = $hash();

    $profile->update(['residence_country' => 'RS']); // the same value: nothing changed
    expect($hash())->toBe($before);

    $profile->update(['min_salary' => 5000]);
    expect($hash())->not->toBe($before);

    $after = $hash();
    $profile->update(['cv_text' => 'PHP and Vue developer']);
    expect($hash())->not->toBe($after);

    $after = $hash();
    $cv = CvVersion::create(['number' => 2, 'label' => 'EN', 'text' => 'PHP and Vue developer']);
    $cv->activate();
    $cv->update(['details' => ['skills' => [['name' => 'PHP', 'level' => 'expert', 'years' => 8]]]]);
    expect($hash())->not->toBe($after);
});

it('stores on each verdict the profile it was made with', function () {
    Queue::fake();
    AppSetting::current()->update(['claude_api_key' => 'k', 'assessment_mode' => AssessmentMode::Api]);
    $check = Assessments::queue(JobPosting::create(['description' => 'x']));
    $hash = Profile::current()->verdictHash();

    $answer = ['eligibility' => ['verdict' => 'eligible'], 'fit_score' => 70];
    app(AssessmentRecorder::class)->record($check, readVerdict($answer));

    expect($check->fresh()->profile_hash)->toBe($hash);
});

it('keeps the profile a check started with, though the owner changed it while Claude was reading', function () {
    Queue::fake();
    $check = JobPosting::create(['description' => 'x'])->assessments()->create([
        'model' => 'claude-haiku-5-5', 'status' => AssessmentStatus::Queued, 'profile_hash' => 'started-with',
    ]);
    Profile::current()->update(['cv_text' => 'a new CV']);

    $answer = ['eligibility' => ['verdict' => 'eligible'], 'fit_score' => 70];
    app(AssessmentRecorder::class)->record($check, readVerdict($answer));

    expect($check->fresh()->profile_hash)->toBe('started-with');
});

it('marks the jobs Claude Code is about to judge with the profile it is given', function () {
    $waiting = JobPosting::create(['description' => 'x'])->assessments()->create([
        'model' => Assessments::CLAUDE_CODE, 'status' => AssessmentStatus::Waiting,
    ]);

    JobsTrackerServer::tool(GetAssessmentInstructions::class)->assertOk();

    expect($waiting->fresh()->profile_hash)->toBe(Profile::current()->verdictHash());
});
