<?php

use App\Ai\LlmGateway;
use App\Assessment\Assessments;
use App\Enums\AssessmentStatus;
use App\Models\AppSetting;
use App\Models\JobPosting;
use App\Models\Profile;

// These run the job through the real database queue and worker, not the sync driver.
beforeEach(function () {
    config(['queue.default' => 'database']);
    Profile::current()->update(['residence_country' => 'RS', 'citizenships' => ['RS'], 'cv_text' => 'PHP developer']);
    $settings = AppSetting::current();
    $settings->activeProvider->update(['api_key' => 'sk-ant-test']);
    $settings->update(['assessment_mode' => 'api']);
    $this->job = JobPosting::create(['description' => 'Senior PHP']);
});

it('runs a job held back by the daily limit on the next day', function () {
    AppSetting::current()->update(['max_assessments_per_day' => 1]);
    JobPosting::create(['description' => 'other'])->assessments()->create(['model' => 'm', 'status' => 'done', 'called_at' => now()]);
    $this->mock(LlmGateway::class)->shouldReceive('structured')->once()
        ->andReturn(['status' => 'empty', 'stop_reason' => 'end_turn', 'data' => null]);

    $a = Assessments::queue($this->job);
    $this->artisan('queue:work', ['--once' => true, '--stop-when-empty' => true]);
    expect($a->fresh()->status)->toBe(AssessmentStatus::Queued)
        ->and($a->fresh()->error)->toBe('Waiting: daily limit reached');

    $this->travelTo(today()->addDay()->addHour());
    $this->artisan('queue:work', ['--once' => true, '--stop-when-empty' => true]);

    expect($a->fresh()->status)->toBe(AssessmentStatus::Done);
});

it('marks the assessment failed when the job crashes unexpectedly', function () {
    $this->mock(LlmGateway::class)->shouldReceive('structured')->andThrow(new TypeError('odd response shape'));

    $a = Assessments::queue($this->job);
    $this->artisan('queue:work', ['--once' => true, '--stop-when-empty' => true]);

    expect($a->fresh()->status)->toBe(AssessmentStatus::Failed)
        ->and($a->fresh()->error)->toContain('odd response shape');
});
