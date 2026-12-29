<?php

declare(strict_types=1);

use App\Assessment\Assessments;
use App\Enums\AssessmentStatus;
use App\Enums\Eligibility;
use App\Enums\SkipReason;
use App\Jobs\AssessJobPosting;
use App\Mcp\Prompts\CheckJobs;
use App\Mcp\Servers\JobsTrackerServer;
use App\Mcp\Tools\GetAssessmentInstructions;
use App\Mcp\Tools\ListWaitingJobs;
use App\Mcp\Tools\SubmitAssessment;
use App\Models\AppSetting;
use App\Models\JobPosting;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

function verdict(string $verdict = 'eligible', int $fit = 80): array
{
    return [
        'company_name' => 'Acme', 'job_title' => 'Senior Laravel Developer', 'location_text' => 'Remote',
        'eligibility' => ['verdict' => $verdict, 'reason' => 'Contractors worldwide', 'quote' => 'We hire contractors anywhere'],
        'remote_policy' => ['type' => 'remote_worldwide', 'allowed_regions' => []],
        'contract_types' => ['contractor'], 'visa_sponsorship' => 'unknown', 'relocation' => 'no',
        'languages_required' => ['English'], 'salary' => ['min' => null, 'max' => null, 'currency' => null, 'period' => null],
        'seniority' => 'senior', 'requirements' => [], 'domain_overlap' => [], 'red_flags' => [],
        'fit_score' => $fit, 'summary' => 'Good match', 'company_fact' => null,
    ];
}

beforeEach(function () {
    Queue::fake();
    Profile::current()->update(['residence_country' => 'RS', 'cv_text' => 'Senior PHP developer, Laravel and Vue']);
    $this->job = JobPosting::create(['description' => 'Laravel role, contractors welcome anywhere']);
});

it('makes new jobs wait for Claude Code by default instead of calling the API', function () {
    $a = Assessments::queue($this->job);

    expect($a->status)->toBe(AssessmentStatus::Waiting)->and($a->model)->toBe('claude-code');
    Queue::assertNothingPushed();
});

it('gives Claude Code the rules, the profile, the CV and the answer schema', function () {
    JobsTrackerServer::tool(GetAssessmentInstructions::class)
        ->assertOk()->assertSee(['Country of residence: RS', 'Senior PHP developer, Laravel and Vue', '"fit_score"']);
});

it('remembers which CV Claude Code judged with, not the one saved while it was reading', function () {
    $a = Assessments::queue($this->job);
    $read = Profile::current()->verdictHash();
    JobsTrackerServer::tool(GetAssessmentInstructions::class)->assertOk();

    Profile::current()->update(['cv_text' => 'a new CV']);
    JobsTrackerServer::tool(SubmitAssessment::class, [
        'assessment_id' => $a->id, 'assessment' => verdict(), 'model' => 'claude-opus-5-5',
    ])->assertOk();

    expect($a->fresh()->profile_hash)->toBe($read)->not->toBe(Profile::current()->verdictHash());
});

it('refuses to hand out instructions while the profile is incomplete', function () {
    Profile::current()->update(['cv_text' => null]);

    JobsTrackerServer::tool(GetAssessmentInstructions::class)->assertHasErrors(['CV']);
});

it('lists the waiting jobs with their posting text', function () {
    $a = Assessments::queue($this->job);
    Assessments::queue(JobPosting::create(['description' => 'second job']));

    JobsTrackerServer::tool(ListWaitingJobs::class, ['limit' => 1])
        ->assertOk()->assertSee(["assessment_id: {$a->id}", 'contractors welcome anywhere', '1 more waiting'])
        ->assertDontSee('second job');
});

it('says so when nothing is waiting', function () {
    JobsTrackerServer::tool(ListWaitingJobs::class)->assertOk()->assertSee('No jobs are waiting');
});

it('saves a verdict from Claude Code and applies it to the job', function () {
    $a = Assessments::queue($this->job);

    JobsTrackerServer::tool(SubmitAssessment::class, [
        'assessment_id' => $a->id, 'model' => 'claude-opus-5-5', 'assessment' => [...verdict(), 'stray' => 'x'],
    ])->assertOk()->assertSee(['Saved: eligible, fit 80', '0 job(s) still waiting']);

    $a->refresh();
    expect($a->status)->toBe(AssessmentStatus::Done)
        ->and($a->eligibility)->toBe(Eligibility::Eligible)
        ->and($a->fit_score)->toBe(80)
        ->and($a->model)->toBe('claude-code · claude-opus-5-5')
        ->and($a->data)->not->toHaveKey('stray')
        ->and($a->data['remote_policy']['type'])->toBe('remote_worldwide')
        ->and($a->data['salary'])->toHaveKey('currency')
        ->and($this->job->fresh()->title)->toBe('Senior Laravel Developer')
        ->and($this->job->fresh()->company->name)->toBe('Acme');
});

it('auto-skips a job Claude Code finds not eligible', function () {
    $a = Assessments::queue($this->job);

    JobsTrackerServer::tool(SubmitAssessment::class, ['assessment_id' => $a->id, 'assessment' => verdict('not_eligible', 20)])->assertOk();

    expect($this->job->fresh()->skip_reason)->toBe(SkipReason::NotEligible);
});

it('rejects a malformed verdict and an assessment that is not waiting', function () {
    $a = Assessments::queue($this->job);

    JobsTrackerServer::tool(SubmitAssessment::class, ['assessment_id' => $a->id, 'assessment' => verdict('maybe')])->assertHasErrors();
    JobsTrackerServer::tool(SubmitAssessment::class, ['assessment_id' => $a->id, 'assessment' => [...verdict(), 'fit_score' => 140]])->assertHasErrors();
    expect($a->fresh()->status)->toBe(AssessmentStatus::Waiting);

    JobsTrackerServer::tool(SubmitAssessment::class, ['assessment_id' => $a->id, 'assessment' => verdict()])->assertOk();
    JobsTrackerServer::tool(SubmitAssessment::class, ['assessment_id' => $a->id, 'assessment' => verdict()])->assertHasErrors(['not waiting']);
});

it('publishes the full assessment schema and a check-jobs prompt', function () {
    expect((new SubmitAssessment)->toArray()['inputSchema']['properties']['assessment']['properties'])
        ->toHaveKeys(['eligibility', 'fit_score', 'company_fact']);
    JobsTrackerServer::prompt(CheckJobs::class)->assertOk()->assertSee('list-waiting-jobs');
});

it('sends the waiting jobs to the API when the owner switches to it', function () {
    Assessments::queue($this->job);
    $this->actingAs(User::factory()->create());
    $settings = ['default_model' => 'claude-haiku-5-5', 'recheck_model' => 'claude-opus-5-5', 'max_assessments_per_day' => 200];

    $this->put('/settings/claude', [...$settings, 'assessment_mode' => 'api'])->assertSessionHasNoErrors();
    Queue::assertNothingPushed(); // no key yet: they keep waiting

    $this->put('/settings/claude', [...$settings, 'assessment_mode' => 'api', 'claude_api_key' => 'sk-ant-test']);

    Queue::assertPushed(AssessJobPosting::class, 1);
    expect($this->job->assessments()->sole()->status)->toBe(AssessmentStatus::Queued)
        ->and(AppSetting::current()->assessment_mode->value)->toBe('api');
});

it('shows the Claude Code setup command in settings', function () {
    $this->actingAs(User::factory()->create())->get('/settings/claude')
        ->assertInertia(fn (Assert $page) => $page->where('settings.assessment_mode', 'claude_code')
            ->where('mcpCommand', fn (string $c) => str_contains($c, 'mcp:start jobs-tracker')));
});
