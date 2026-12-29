<?php

declare(strict_types=1);

use App\Enums\ClosedReason;
use App\Enums\EventType;
use App\Enums\Stage;
use App\Enums\Step;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

it('sets a step that belongs to the job\'s stage and logs it on the timeline', function () {
    $job = JobPosting::create(['description' => 'x', 'stage' => 'interviewing']);

    $this->patch("/jobs/{$job->id}/step", ['step' => 'technical'])->assertSessionHasNoErrors();

    expect($job->fresh()->step)->toBe(Step::Technical)
        ->and($job->events()->sole()->only(['type', 'body']))
        ->toBe(['type' => EventType::StepChanged, 'body' => 'interviewing: technical']);
});

it('refuses a step of another stage', function () {
    $job = JobPosting::create(['description' => 'x', 'stage' => 'applied']);

    $this->patch("/jobs/{$job->id}/step", ['step' => 'technical'])->assertSessionHasErrors('step');

    expect($job->fresh()->step)->toBeNull();
});

it('clears the step', function () {
    $job = JobPosting::create(['description' => 'x', 'stage' => 'offer', 'step' => 'negotiating']);

    $this->patch("/jobs/{$job->id}/step", ['step' => null])->assertSessionHasNoErrors();

    expect($job->fresh()->step)->toBeNull();
});

it('drops the step when the job moves to another stage', function () {
    $job = JobPosting::create(['description' => 'x', 'stage' => 'interviewing', 'step' => 'final']);

    $this->patch("/jobs/{$job->id}/stage", ['stage' => 'offer'])->assertSessionHasNoErrors();

    expect($job->fresh()->stage)->toBe(Stage::Offer)->and($job->fresh()->step)->toBeNull();
});

it('closes a job as hired or offer declined', function (string $reason) {
    $job = JobPosting::create(['description' => 'x', 'stage' => 'offer']);

    $this->patch("/jobs/{$job->id}/stage", ['stage' => 'closed', 'closed_reason' => $reason])
        ->assertSessionHasNoErrors();

    expect($job->fresh()->closed_reason)->toBe(ClosedReason::from($reason));
})->with(['hired', 'offer_declined']);

it('puts the step and closed reason on the board cards', function () {
    JobPosting::create(['description' => 'x', 'stage' => 'interviewing', 'step' => 'test_task']);
    JobPosting::create(['description' => 'x', 'stage' => 'closed', 'closed_reason' => 'hired']);

    $this->get('/board')->assertInertia(fn (Assert $page) => $page
        ->where('lanes.interviewing.0.step', 'test_task')
        ->where('lanes.closed.0.closed_reason', 'hired')
        ->has('lanes.to_apply'));
});

it('renames the old stage values in jobs, reply suggestions and timelines', function () {
    $migration = require database_path('migrations/2026_12_25_200000_rename_stages_and_add_step.php');
    $migration->down();
    $job = JobPosting::create(['description' => 'x']);
    DB::table('job_postings')->where('id', $job->id)->update(['stage' => 'in_process']);
    $job->events()->create(['type' => 'stage_changed', 'body' => 'shortlisted → in_process', 'occurred_at' => now()]);

    $migration->up();

    expect($job->fresh()->stage)->toBe(Stage::Interviewing)
        ->and($job->events()->sole()->body)->toBe('to_apply → interviewing');
});
