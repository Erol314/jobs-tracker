<?php

declare(strict_types=1);

use App\Assessment\ClaudeGateway;
use App\Enums\DescriptionFormat;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    // The queued assessment runs synchronously in tests; keep it off the network.
    $this->mock(ClaudeGateway::class)->shouldReceive('structured')->andReturn(['stop_reason' => 'end_turn', 'data' => null]);
    $this->actingAs(User::factory()->create());
});

$jobPage = '<html><head><title>Senior PHP</title><script>var tracking = "SECRET-SCRIPT";</script><style>.x{}</style></head><body><h1>Senior PHP Developer</h1><p>'
    .str_repeat('We build Laravel and Vue products for logistics customers across Europe. ', 12).'</p></body></html>';

it('adds a job from pasted text', function () {
    $response = $this->post('/jobs', ['text' => 'Senior PHP developer, remote, contractors welcome.']);

    $job = JobPosting::sole();
    $response->assertRedirect("/jobs/{$job->id}");
    expect($job->description)->toBe('Senior PHP developer, remote, contractors welcome.')
        ->and($job->description_format)->toBe(DescriptionFormat::Text)
        ->and($job->source)->toBe('manual')
        ->and($job->url)->toBeNull()
        ->and($job->assessments()->count())->toBe(1);
});

it('adds a job from a url', function () use ($jobPage) {
    Http::fake(['jobs.example.com/*' => Http::response($jobPage)]);

    $this->post('/jobs', ['url' => 'https://jobs.example.com/senior-php'])->assertSessionHasNoErrors();

    $job = JobPosting::sole();
    expect($job->url)->toBe('https://jobs.example.com/senior-php')
        ->and($job->description)->toContain('## Senior PHP Developer')
        ->and($job->description_format)->toBe(DescriptionFormat::Markdown)
        ->and($job->description)->not->toContain('SECRET-SCRIPT');
});

it('asks for the text when the page cannot be read', function (int $status, string $body) {
    Http::fake(['jobs.example.com/*' => Http::response($body, $status)]);

    $this->post('/jobs', ['url' => 'https://jobs.example.com/x'])
        ->assertSessionHasErrors(['text' => "Couldn't read this page (login or JavaScript). Paste the job description."]);

    expect(JobPosting::count())->toBe(0);
})->with([
    'forbidden' => [403, 'Sign in'],
    'too short' => [200, '<html><body><div id="app"></div></body></html>'],
]);

it('uses the pasted text when both are given', function () {
    Http::fake();

    $this->post('/jobs', ['url' => 'https://jobs.example.com/y', 'text' => 'Pasted description']);

    Http::assertNothingSent();
    expect(JobPosting::sole()->description)->toBe('Pasted description')
        ->and(JobPosting::sole()->url)->toBe('https://jobs.example.com/y');
});

it('does not add the same url twice', function () {
    $existing = JobPosting::create(['url' => 'https://jobs.example.com/z', 'description' => 'x']);

    $this->post('/jobs', ['url' => 'https://jobs.example.com/z', 'text' => 'again'])
        ->assertRedirect("/jobs/{$existing->id}")
        ->assertSessionHas('inertia.flash_data.toast.message', 'Already on your board');

    expect(JobPosting::count())->toBe(1);
});

it('requires a url or text', function () {
    $this->post('/jobs', [])->assertSessionHasErrors('text');
});

it('rejects non-http urls', function () {
    $this->post('/jobs', ['url' => 'ftp://example.com/job', 'text' => 'x'])->assertSessionHasErrors('url');
});

it('shows the add form', function () {
    $this->get('/jobs/create')->assertOk();
});

it('redirects guests', function () {
    auth()->logout();
    $this->get('/jobs/create')->assertRedirect('/login');
    $this->post('/jobs', ['text' => 'x'])->assertRedirect('/login');
});

it('shows the description formatted, next to the original text', function () {
    $text = "Responsibilities\n\n- Build APIs\n\n- Ship fast";
    $job = JobPosting::create(['description' => $text, 'source' => 'manual']);

    $this->get("/jobs/{$job->id}")->assertInertia(fn ($page) => $page
        ->where('job.description', $text)
        ->where('job.description_html', implode("\n", [
            '<h3>Responsibilities</h3>', '<ul>', '<li>Build APIs</li>', '<li>Ship fast</li>', '</ul>',
        ])));
});
