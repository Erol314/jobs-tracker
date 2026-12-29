<?php

declare(strict_types=1);

use App\Enums\ClosedReason;
use App\Enums\Eligibility;
use App\Enums\EventType;
use App\Enums\Stage;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\JobPosting;
use App\Models\Profile;
use Illuminate\Support\Facades\DB;

it('finds or creates a company by normalized name', function () {
    $a = Company::findOrCreateByName('Xebia');
    $b = Company::findOrCreateByName('XEBIA ');

    expect($a->id)->toBe($b->id)
        ->and(Company::count())->toBe(1)
        ->and($a->name)->toBe('Xebia');
});

it('stores the claude api key encrypted', function () {
    $settings = AppSetting::current();
    $settings->update(['claude_api_key' => 'sk-ant-test-123']);

    expect(DB::table('app_settings')->value('claude_api_key'))->not->toBe('sk-ant-test-123')
        ->and($settings->fresh()->claude_api_key)->toBe('sk-ant-test-123');
});

it('has default settings', function () {
    $s = AppSetting::current();

    expect($s->default_model)->toBe('claude-haiku-5-5')
        ->and($s->recheck_model)->toBe('claude-opus-5-5')
        ->and($s->max_assessments_per_day)->toBe(200)
        ->and(AppSetting::current()->id)->toBe($s->id);
});

it('knows when the profile is complete', function () {
    $p = Profile::current();
    expect($p->isComplete())->toBeFalse();

    $p->update(['residence_country' => 'RS', 'cv_text' => 'PHP developer']);
    expect(Profile::current()->isComplete())->toBeTrue()
        ->and(Profile::count())->toBe(1);
});

it('moves a job between stages and records the event', function () {
    $job = JobPosting::create(['description' => 'Senior PHP']);
    expect($job->fresh()->stage)->toBe(Stage::Inbox);

    $job->moveTo(Stage::Closed, ClosedReason::Ghosted);
    $job->refresh();

    expect($job->stage)->toBe(Stage::Closed)
        ->and($job->closed_reason)->toBe(ClosedReason::Ghosted)
        ->and($job->stage_changed_at)->not->toBeNull()
        ->and($job->events()->count())->toBe(1)
        ->and($job->events()->first()->type)->toBe(EventType::StageChanged)
        ->and($job->events()->first()->body)->toBe('inbox → closed');

    $job->moveTo(Stage::Applied);
    expect($job->fresh()->closed_reason)->toBeNull();
});

it('ranks eligibility', function () {
    expect(Eligibility::Eligible->rank())->toBeLessThan(Eligibility::Likely->rank())
        ->and(Eligibility::Likely->rank())->toBeLessThan(Eligibility::Unclear->rank())
        ->and(Eligibility::Unclear->rank())->toBeLessThan(Eligibility::NotEligible->rank());
});

it('returns the latest assessment', function () {
    $job = JobPosting::create(['description' => 'x']);
    $job->assessments()->create(['model' => 'claude-haiku-5-5', 'status' => 'done']);
    $this->travel(1)->minutes();
    $latest = $job->assessments()->create(['model' => 'claude-opus-5-5', 'status' => 'queued']);

    expect($job->latestAssessment->id)->toBe($latest->id);
});
