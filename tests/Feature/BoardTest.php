<?php

declare(strict_types=1);

use App\Assessment\Assessments;
use App\Enums\AssessmentStatus;
use App\Enums\ClosedReason;
use App\Enums\EventType;
use App\Enums\SkipReason;
use App\Enums\Stage;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\CompanyHiringFact;
use App\Models\JobAssessment;
use App\Models\JobPosting;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

function jobWith(?string $eligibility, ?int $score, array $attrs = []): JobPosting
{
    $title = 'job '.($eligibility ?? '-').' '.($score ?? '-');
    $job = JobPosting::create(['description' => 'x', 'title' => $title] + $attrs);
    if ($eligibility !== null) {
        $job->assessments()->create([
            'model' => 'claude-haiku-5-5', 'status' => 'done', 'eligibility' => $eligibility, 'fit_score' => $score,
            'data' => ['eligibility' => ['verdict' => $eligibility, 'reason' => 'because', 'quote' => 'q'], 'remote_policy' => ['type' => 'remote_regions', 'allowed_regions' => []]],
        ]);
    }

    return $job;
}

beforeEach(fn () => $this->actingAs(User::factory()->create()));

it('redirects guests', function () {
    auth()->logout();
    $job = JobPosting::create(['description' => 'x']);
    $this->get('/board')->assertRedirect('/login');
    $this->patch("/jobs/{$job->id}/stage", ['stage' => 'applied'])->assertRedirect('/login');
    $this->post("/jobs/{$job->id}/override")->assertRedirect('/login');
});

it('sends the dashboard to the board', function () {
    $this->get('/dashboard')->assertRedirect('/board');
});

it('starts with the side panel pinned, until the owner unpins it', function () {
    $this->get('/board')->assertInertia(fn (Assert $page) => $page->where('sidebarOpen', true));
    $this->withUnencryptedCookie('sidebar_state', 'false')->get('/board')
        ->assertInertia(fn (Assert $page) => $page->where('sidebarOpen', false));
});

it('groups jobs by stage and orders the inbox by eligibility then score', function () {
    $unassessed = jobWith(null, null);
    $unclear = jobWith('unclear', 95);
    $likely = jobWith('likely', 90);
    $eligible = jobWith('eligible', 60);
    $eligibleTop = jobWith('eligible', 80, ['location_text' => 'Belgrade, Serbia', 'source' => 'himalayas']);
    $applied = jobWith('eligible', 70, ['stage' => 'applied']);

    $this->get('/board')->assertInertia(fn (Assert $page) => $page->component('Board')
        ->where('lanes.inbox.0.id', $eligibleTop->id)
        ->where('lanes.inbox.1.id', $eligible->id)
        ->where('lanes.inbox.2.id', $likely->id)
        ->where('lanes.inbox.3.id', $unclear->id)
        ->where('lanes.inbox.4.id', $unassessed->id)
        ->where('lanes.inbox.0.eligibility', 'eligible')
        ->where('lanes.inbox.0.fit_score', 80)
        ->where('lanes.inbox.0.remote_policy_type', 'remote_regions')
        ->where('lanes.inbox.0.source', 'himalayas')
        ->where('lanes.inbox.0.location', 'Belgrade, Serbia')
        ->where('lanes.applied.0.id', $applied->id)
        ->has('lanes.closed', 0)
        ->where('skipped_count', 0));
});

it('keeps the last verdict on the card while a new check is under way', function () {
    $job = jobWith('likely', 70);
    $job->assessments()->create(['model' => 'claude-haiku-5-5', 'status' => 'queued']);

    $this->get('/board')->assertInertia(fn (Assert $page) => $page
        ->where('lanes.inbox.0.eligibility', 'likely')
        ->where('lanes.inbox.0.fit_score', 70)
        ->where('lanes.inbox.0.assessment_status', 'queued'));
});

it('keeps skipped jobs off the lanes and lists them in the skipped view', function () {
    $skipped = jobWith('not_eligible', 40, ['skip_reason' => SkipReason::NotEligible]);

    $this->get('/board')->assertInertia(fn (Assert $page) => $page->has('lanes.inbox', 0)->where('skipped_count', 1));
    $this->get('/board?view=skipped')->assertInertia(fn (Assert $page) => $page
        ->where('skipped.0.id', $skipped->id)
        ->where('skipped.0.skip_reason', 'not_eligible')
        ->where('skipped.0.eligibility_reason', 'because')
        ->where('skipped.0.quote', 'q'));
});

it('moves a job to another stage', function () {
    $job = JobPosting::create(['description' => 'x']);

    $this->patch("/jobs/{$job->id}/stage", ['stage' => 'applied'])->assertRedirect();

    expect($job->fresh()->stage)->toBe(Stage::Applied)
        ->and($job->events()->first()->type)->toBe(EventType::StageChanged);
});

it('requires a reason to close a job', function () {
    $job = JobPosting::create(['description' => 'x']);

    $this->patch("/jobs/{$job->id}/stage", ['stage' => 'closed'])->assertSessionHasErrors('closed_reason');
    expect($job->fresh()->stage)->toBe(Stage::Inbox);

    $this->patch("/jobs/{$job->id}/stage", ['stage' => 'closed', 'closed_reason' => 'ghosted'])->assertSessionHasNoErrors();
    expect($job->fresh()->closed_reason)->toBe(ClosedReason::Ghosted);
});

it('takes an auto-skipped job off the skipped list when it is moved onward', function () {
    $job = jobWith('not_eligible', 40, ['skip_reason' => 'not_eligible']);

    $this->patch("/jobs/{$job->id}/stage", ['stage' => 'applied'])->assertRedirect();

    $job->refresh();
    expect($job->stage)->toBe(Stage::Applied)->and($job->skip_reason)->toBeNull()->and($job->overridden_at)->not->toBeNull();
});

it('keeps an auto-skipped job skipped when it is closed', function () {
    $job = jobWith('not_eligible', 40, ['skip_reason' => 'not_eligible']);

    $this->patch("/jobs/{$job->id}/stage", ['stage' => 'closed', 'closed_reason' => 'not_interested'])->assertSessionHasNoErrors();

    expect($job->fresh()->skip_reason)->not->toBeNull()->and($job->fresh()->overridden_at)->toBeNull();
});

it('rejects an unknown stage', function () {
    $job = JobPosting::create(['description' => 'x']);
    $this->patch("/jobs/{$job->id}/stage", ['stage' => 'hired-on-the-moon'])->assertSessionHasErrors('stage');
});

it('overrides a skipped job and records a user fact', function () {
    Profile::current()->update(['residence_country' => 'RS']);
    $company = Company::findOrCreateByName('Shiftbase');
    $job = jobWith('not_eligible', 40, ['skip_reason' => SkipReason::NotEligible, 'company_id' => $company->id]);

    $this->post("/jobs/{$job->id}/override", ['record_company_fact' => true])->assertRedirect();

    $job->refresh();
    $fact = CompanyHiringFact::sole();
    expect($job->skip_reason)->toBeNull()
        ->and($job->overridden_at)->not->toBeNull()
        ->and($fact->source)->toBe('user')
        ->and($fact->can_hire)->toBeTrue()
        ->and($fact->country)->toBe('RS')
        ->and($fact->company_id)->toBe($company->id);
});

it('overrides without recording a fact', function () {
    $job = jobWith('not_eligible', 40, ['skip_reason' => SkipReason::NotEligible]);

    $this->post("/jobs/{$job->id}/override", ['record_company_fact' => false]);

    expect($job->fresh()->skip_reason)->toBeNull()->and(CompanyHiringFact::count())->toBe(0);
});

it('counts the waiting checks that no Claude Code run has started for', function () {
    Queue::fake();
    $jobs = collect(range(1, 3))->map(fn () => JobPosting::create(['description' => 'x']));
    $jobs->each(fn (JobPosting $j) => Assessments::queue($j));
    Assessments::runInClaudeCode([$jobs[0]->latestAssessment->id]);

    $this->get('/board')->assertInertia(fn (Assert $page) => $page->where('waiting_count', 2));

    AppSetting::current()->update(['assessment_mode' => 'api']);
    $this->get('/board')->assertInertia(fn (Assert $page) => $page->where('waiting_count', 0));
});

it('says on the card that Claude Code is at work on it', function () {
    $job = jobWith('eligible', 70);
    JobAssessment::create(['job_posting_id' => $job->id, 'model' => 'claude-code',
        'status' => AssessmentStatus::Waiting, 'run_requested_at' => now()]);

    $this->get('/board')->assertInertia(fn (Assert $page) => $page
        ->where('lanes.inbox.0.running', true)->where('lanes.inbox.0.eligibility', 'eligible'));
    $this->travel(JobAssessment::RUN_MINUTES + 1)->minutes();
    $this->get('/board')->assertInertia(fn (Assert $page) => $page->where('lanes.inbox.0.running', false));
});
