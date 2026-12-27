<?php

use App\Enums\EventType;
use App\Jobs\AssessJobPosting;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\JobEvent;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $company = Company::findOrCreateByName('Dyflexis');
    $company->hiringFacts()->create(['country' => 'RS', 'can_hire' => false, 'evidence' => 'NL residents only', 'source' => 'claude', 'learned_at' => now()]);
    $this->job = JobPosting::create(['description' => 'Full stack PHP & Vue', 'title' => 'Senior Full Stack', 'company_id' => $company->id, 'url' => 'https://example.com/j']);
    $this->job->assessments()->create([
        'model' => 'claude-haiku-5-5', 'status' => 'done', 'eligibility' => 'not_eligible', 'fit_score' => 70,
        'data' => ['eligibility' => ['verdict' => 'not_eligible', 'reason' => 'NL only', 'quote' => 'You live in the Netherlands.']],
    ]);
});

it('shows the job with its assessment, events and company facts', function () {
    $this->job->events()->create(['type' => 'note', 'body' => 'Recruiter called', 'occurred_at' => now()]);

    $this->get("/jobs/{$this->job->id}")->assertInertia(fn (Assert $page) => $page->component('Jobs/Show')
        ->where('job.title', 'Senior Full Stack')
        ->where('job.company', 'Dyflexis')
        ->where('job.description', 'Full stack PHP & Vue')
        ->where('assessment.data.eligibility.quote', 'You live in the Netherlands.')
        ->has('assessments', 1)
        ->where('events.0.body', 'Recruiter called')
        ->where('facts.0.evidence', 'NL residents only'));
});

it('adds a note to the timeline', function () {
    $this->post("/jobs/{$this->job->id}/events", ['type' => 'note', 'body' => 'Sent a follow-up'])->assertRedirect();

    $event = JobEvent::sole();
    expect($event->type)->toBe(EventType::Note)
        ->and($event->body)->toBe('Sent a follow-up')
        ->and($event->occurred_at)->not->toBeNull();
});

it('stores the cv that was sent and lets the owner download it', function () {
    Storage::fake('local');

    $this->post("/jobs/{$this->job->id}/events", [
        'type' => 'cv_sent', 'body' => 'v2 EN', 'occurred_at' => '2026-12-20 10:00:00',
        'file' => UploadedFile::fake()->create('CV Sezgin v2.pdf', 120, 'application/pdf'),
    ])->assertSessionHasNoErrors();

    $event = JobEvent::sole();
    Storage::disk('local')->assertExists($event->file_path);
    expect($event->file_path)->toStartWith('cv/')
        ->and($event->occurred_at->toDateTimeString())->toBe('2026-12-20 10:00:00');

    $this->get("/events/{$event->id}/file")->assertOk()->assertDownload();
});

it('returns 404 for an event without a file', function () {
    $event = $this->job->events()->create(['type' => 'note', 'body' => 'x', 'occurred_at' => now()]);
    $this->get("/events/{$event->id}/file")->assertNotFound();
});

it('does not accept what only the app may write, or executables, as events', function () {
    foreach (['stage_changed', 'email'] as $type) {
        $this->post("/jobs/{$this->job->id}/events", ['type' => $type, 'body' => 'x'])->assertSessionHasErrors('type');
    }
    $this->post("/jobs/{$this->job->id}/events", [
        'type' => 'cv_sent', 'file' => UploadedFile::fake()->create('cv.exe', 10, 'application/x-msdownload'),
    ])->assertSessionHasErrors('file');
    $this->post("/jobs/{$this->job->id}/events", [
        'type' => 'note', 'file' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf'),
    ])->assertSessionHasErrors('file');
    expect(JobEvent::count())->toBe(0);
});

it('checks again with the model of the button', function (string $button, string $model) {
    Queue::fake();
    AppSetting::current()->update(['assessment_mode' => 'api']);

    $this->post("/jobs/{$this->job->id}/recheck", ['model' => $button])->assertRedirect();

    expect($this->job->assessments()->latest('id')->first()->model)->toBe($model);
    Queue::assertPushed(AssessJobPosting::class);
})->with([['recheck', 'claude-opus-5-5'], ['default', 'claude-haiku-5-5']]);

it('rejects an unknown re-check model choice', function () {
    $this->post("/jobs/{$this->job->id}/recheck", ['model' => 'gpt'])->assertSessionHasErrors('model');
});
