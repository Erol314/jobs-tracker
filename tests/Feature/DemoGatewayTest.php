<?php

declare(strict_types=1);

use App\Ai\LlmGateway;
use App\Assessment\Assessments;
use App\Demo\DemoAnswers;
use App\Enums\AssessmentStatus;
use App\Enums\Eligibility;
use App\Models\AiCall;
use App\Models\AppSetting;
use App\Models\JobPosting;
use App\Models\Profile;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['app.demo' => true]);
    Http::preventStrayRequests();
    Profile::current()->update(['residence_country' => 'RS', 'citizenships' => ['RS'],
        'cv_text' => "Senior PHP developer\nLaravel and Vue, 9 years."]);
    AppSetting::current()->update(['claude_api_key' => 'demo', 'assessment_mode' => 'api']);
});

it('checks a job in demo mode without Claude, through the same recording and ledger', function () {
    $job = JobPosting::create(['title' => 'Backend Engineer', 'location_text' => 'Remote (EU)',
        'description' => 'We use PHP, Laravel and Kubernetes.']);

    $assessment = Assessments::queue($job)->fresh();

    expect($assessment->status)->toBe(AssessmentStatus::Done)
        ->and($assessment->eligibility)->toBe(Eligibility::Eligible)
        ->and($assessment->fit_score)->toBeGreaterThan(0)->toBeLessThan(100)
        ->and($assessment->data['summary'])->toStartWith(DemoAnswers::NOTE)
        ->and(AiCall::count())->toBe(1);
});

it('offers the built-in models in demo mode', function () {
    expect(array_column(app(LlmGateway::class)->models(), 'line'))->toContain('haiku', 'sonnet', 'opus');
});
