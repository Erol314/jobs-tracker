<?php

declare(strict_types=1);

use App\Enums\EventType;
use App\Jobs\AssessJobPosting;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\JobEvent;
use App\Models\JobPosting;
use App\Models\Profile;
use App\Models\User;
use App\Support\UploadError;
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
        ->where('description.text', 'Full stack PHP & Vue')
        ->where('assessment.data.eligibility.quote', 'You live in the Netherlands.')
        ->has('assessments', 1)
        ->where('events.0.body', 'Recruiter called')
        ->where('facts.0.evidence', 'NL residents only')
        ->where('maxFileBytes', UploadError::MAX_CV_BYTES)
        ->where('serverMaxBytes', UploadError::serverLimitBytes()));
});

it('leaves the posting out of the reload while background work runs', function () {
    $this->get("/jobs/{$this->job->id}")->assertInertia(fn (Assert $page) => $page
        ->reloadOnly(['job', 'assessment', 'assessments', 'facts', 'events'], fn (Assert $reload) => $reload
            ->where('job.title', 'Senior Full Stack')
            ->has('assessments', 1)
            ->missing('job.description')
            ->missing('description')
            ->missing('cvVersions')));
});

it('redirects back with a file error when an event upload exceeds post_max_size', function () {
    $postMax = UploadError::iniBytes('post_max_size');
    if ($postMax <= 0) {
        $this->markTestSkipped('post_max_size is unlimited.');
    }

    $url = "/jobs/{$this->job->id}";
    $this->from($url)
        ->withServerVariables(['CONTENT_LENGTH' => (string) ($postMax + 1024)])
        ->post("{$url}/events")
        ->assertRedirect($url)
        ->assertSessionHasErrors('file');
    expect(session('errors')->first('file'))
        ->toContain('too large')
        ->not->toContain('php.ini');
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

    $event = JobEvent::where('type', EventType::CvSent)->sole();
    Storage::disk('local')->assertExists($event->file_path);
    expect($event->file_path)->toStartWith('cv/')
        ->and($event->occurred_at->toDateTimeString())->toBe('2026-12-20 10:00:00');

    $this->get("/events/{$event->id}/file")->assertOk()->assertDownload();
});

it('returns 404 for an event without a file', function () {
    $event = $this->job->events()->create(['type' => 'note', 'body' => 'x', 'occurred_at' => now()]);
    $this->get("/events/{$event->id}/file")->assertNotFound();
});

it('does not accept stage changes or executables as events', function () {
    $this->post("/jobs/{$this->job->id}/events", ['type' => 'stage_changed', 'body' => 'x'])->assertSessionHasErrors('type');
    $this->post("/jobs/{$this->job->id}/events", [
        'type' => 'cv_sent', 'file' => UploadedFile::fake()->create('cv.exe', 10, 'application/x-msdownload'),
    ])->assertSessionHasErrors('file');
    $this->post("/jobs/{$this->job->id}/events", [
        'type' => 'note', 'file' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf'),
    ])->assertSessionHasErrors('file');
    expect(JobEvent::count())->toBe(0);
});

it('re-checks with the re-check model', function () {
    Queue::fake();
    AppSetting::current()->update(['assessment_mode' => 'api']);

    $this->post("/jobs/{$this->job->id}/recheck", ['model' => 'recheck'])->assertRedirect();

    expect($this->job->assessments()->latest('id')->first()->model)->toBe('claude-opus-5-5');
    Queue::assertPushed(AssessJobPosting::class);
});

it('retries with the default model', function () {
    Queue::fake();
    AppSetting::current()->update(['default_model' => 'claude-haiku-5-5', 'assessment_mode' => 'api']);

    $this->post("/jobs/{$this->job->id}/recheck", ['model' => 'default']);

    expect($this->job->assessments()->latest('id')->first()->model)->toBe('claude-haiku-5-5');
});

it('rejects an unknown re-check model choice', function () {
    $this->post("/jobs/{$this->job->id}/recheck", ['model' => 'gpt'])->assertSessionHasErrors('model');
});

it('warns that Himalayas blocks Apply when the job is limited to countries the owner cannot work from', function () {
    Profile::current()->update(['residence_country' => 'RS', 'citizenships' => ['RS']]);
    $this->job->update([
        'source' => 'himalayas', 'url' => 'https://himalayas.app/companies/dyflexis/jobs/1',
        'allowed_countries' => ['Spain'],
        'also_seen' => [['source' => 'remotive', 'url' => 'https://remotive.com/remote/jobs/1']],
    ]);

    $this->get("/jobs/{$this->job->id}")->assertInertia(fn (Assert $page) => $page
        ->where('applyBlocked.board', 'Himalayas')
        ->where('applyBlocked.countries', ['Spain'])
        ->where('applyBlocked.elsewhere', [
            ['source' => 'Remotive', 'url' => 'https://remotive.com/remote/jobs/1', 'location' => null],
        ])
        ->where('applyBlocked.search_url', 'https://duckduckgo.com/?q='
            .rawurlencode('Dyflexis "Senior Full Stack" careers')));
});

it('lists where the job was found, the company\'s own board first and boards that gate Apply last', function () {
    $this->job->update([
        'source' => 'himalayas', 'url' => 'https://himalayas.app/companies/dyflexis/jobs/1',
        'also_seen' => [
            ['source' => 'remotive', 'url' => 'https://remotive.com/remote/jobs/1'],
            ['source' => 'greenhouse', 'url' => 'https://job-boards.greenhouse.io/dyflexis/jobs/1'],
        ],
    ]);

    $this->get("/jobs/{$this->job->id}")->assertInertia(fn (Assert $page) => $page
        ->where('job.source', 'Himalayas')
        ->where('job.links', [
            ['source' => 'Greenhouse', 'url' => 'https://job-boards.greenhouse.io/dyflexis/jobs/1'],
            ['source' => 'Remotive', 'url' => 'https://remotive.com/remote/jobs/1'],
            ['source' => 'Himalayas', 'url' => 'https://himalayas.app/companies/dyflexis/jobs/1'],
        ]));
});

it('keeps the address of a job added by hand first', function () {
    $this->job->update([
        'source' => 'manual', 'also_seen' => [['source' => 'remotive', 'url' => 'https://remotive.com/1']],
    ]);

    $this->get("/jobs/{$this->job->id}")->assertInertia(fn (Assert $page) => $page
        ->where('job.links.0', ['source' => 'added by hand', 'url' => 'https://example.com/j'])
        ->where('job.links.1.source', 'Remotive'));
});

it('says where the company\'s own posting places the job', function () {
    Profile::current()->update(['residence_country' => 'RS']);
    $this->job->update(['source' => 'himalayas', 'allowed_countries' => ['Spain'], 'also_seen' => [
        ['source' => 'rippling', 'url' => 'https://ats.rippling.com/dyflexis/jobs/1', 'location' => 'Remote'],
    ]]);

    $this->get("/jobs/{$this->job->id}")->assertInertia(fn (Assert $page) => $page
        ->where('applyBlocked.elsewhere.0.source', 'Rippling')
        ->where('applyBlocked.elsewhere.0.location', 'Remote')
        ->where('job.links.0.url', 'https://ats.rippling.com/dyflexis/jobs/1'));
});

it('does not warn when a country the owner can work from is listed', function (array $profile) {
    Profile::current()->update($profile);
    $this->job->update(['source' => 'himalayas', 'allowed_countries' => ['Spain', 'Serbia']]);

    $this->get("/jobs/{$this->job->id}")->assertInertia(fn (Assert $page) => $page->where('applyBlocked', null));
})->with([
    'lives there' => [['residence_country' => 'RS']],
    'citizen' => [['residence_country' => 'BA', 'citizenships' => ['RS']]],
]);

it('counts EU work authorization as a permit for every EU country', function () {
    Profile::current()->update(['residence_country' => 'RS', 'has_eu_work_authorization' => true]);
    $this->job->update(['source' => 'himalayas', 'allowed_countries' => ['Spain']]);

    $this->get("/jobs/{$this->job->id}")->assertInertia(fn (Assert $page) => $page->where('applyBlocked', null));
});

it('does not warn for a board whose Apply is not gated, or with no limit', function (string $source, array $countries) {
    Profile::current()->update(['residence_country' => 'RS']);
    $this->job->update(['source' => $source, 'allowed_countries' => $countries]);

    $this->get("/jobs/{$this->job->id}")->assertInertia(fn (Assert $page) => $page->where('applyBlocked', null));
})->with([
    'company board' => ['greenhouse', ['Spain']],
    'no limit' => ['himalayas', []],
]);
