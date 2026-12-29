<?php

declare(strict_types=1);

use App\Assessment\AssessmentRecorder;
use App\Assessment\Assessments;
use App\Assessment\Rechecks;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Enums\Stage;
use App\Jobs\AssessJobPosting;
use App\Jobs\RunClaudeCodeCheck;
use App\Models\AppSetting;
use App\Models\CvVersion;
use App\Models\JobAssessment;
use App\Models\JobPosting;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Queue::fake();
    Profile::current()->update(['residence_country' => 'RS', 'citizenships' => ['RS'], 'cv_text' => 'old CV']);
    AppSetting::current()->update([
        'claude_api_key' => 'sk-ant-test', 'assessment_mode' => AssessmentMode::Api,
        'default_model' => 'claude-haiku-5-5', 'max_assessments_per_day' => 5,
    ]);
    $this->actingAs(User::factory()->create());
});

/** @param array<model-property<JobPosting>, mixed> $attributes */
function recordedJob(array $attributes = [], string $verdict = 'eligible', int $fit = 70): JobPosting
{
    $job = JobPosting::create(['description' => 'Senior PHP', 'title' => 'PHP', ...$attributes]);
    $check = Assessments::queue($job);
    $answer = ['eligibility' => ['verdict' => $verdict], 'fit_score' => $fit];
    app(AssessmentRecorder::class)->record($check, readVerdict($answer));

    return $job;
}

$newCv = fn () => CvVersion::create(['number' => 9, 'label' => 'new', 'text' => 'new CV'])->activate();
$counts = fn () => array_slice(Rechecks::summary(), 0, 2);

it('is for signed-in owners only', function () {
    auth()->logout();

    $this->post('/board/recheck', ['scope' => 'all'])->assertRedirect('/login');
});

it('knows which jobs were checked with an earlier CV', function () use ($newCv, $counts) {
    recordedJob();
    expect($counts())->toBe(['outdated' => 0, 'total' => 1]);

    $newCv();
    expect($counts())->toBe(['outdated' => 1, 'total' => 1]);
    $this->get('/board')->assertInertia(fn (Assert $page) => $page
        ->where('recheck.outdated', 1)->where('recheck.total', 1)
        ->where('recheck.model', 'Claude Haiku 5.5')->where('recheck.left_today', 5));

    recordedJob();
    expect($counts())->toBe(['outdated' => 1, 'total' => 2]);
});

it('does not count a profile save that changes nothing a verdict depends on', function () use ($counts) {
    recordedJob();
    $this->travel(1)->minutes();
    Profile::current()->touch();

    expect($counts())->toBe(['outdated' => 0, 'total' => 1]);
});

it('goes by the time of the change for verdicts from before the hash was kept', function () use ($newCv, $counts) {
    recordedJob();
    JobAssessment::query()->update(['profile_hash' => null]);
    expect($counts()['outdated'])->toBe(0);

    $this->travel(1)->minutes();
    $newCv();
    expect($counts()['outdated'])->toBe(1);
});

it('checks the outdated jobs again, once', function () use ($newCv, $counts) {
    $job = recordedJob();
    $newCv();
    $current = recordedJob();
    Queue::fake();

    $this->post('/board/recheck', ['scope' => 'outdated'])->assertRedirect()
        ->assertInertiaFlash('toast.message', 'Checking 1 job again.');
    $this->post('/board/recheck', ['scope' => 'outdated']); // pressed twice: it is under way already

    Queue::assertPushed(AssessJobPosting::class, 1);
    expect($job->assessments()->count())->toBe(2)->and($current->assessments()->count())->toBe(1)
        ->and($counts())->toBe(['outdated' => 0, 'total' => 1]);
});

it('checks only the Inbox and To apply, where the verdict decides what to apply to', function () {
    recordedJob();
    recordedJob([], 'likely');
    recordedJob(['stage' => Stage::Applied]);
    recordedJob(['stage' => Stage::Closed]);
    recordedJob([], 'not_eligible'); // auto-skipped, so not on the board
    Queue::fake();

    $this->post('/board/recheck', ['scope' => 'all'])->assertRedirect();

    Queue::assertPushed(AssessJobPosting::class, 2);
});

it('keeps the last verdict on the card while the new check is under way', function () {
    $job = recordedJob();
    Rechecks::start(false);

    expect($job->latestAssessment()->first()->status)->toBe(AssessmentStatus::Queued);
    // An eligible job with a good fit has been moved to "To apply" by its stage rule.
    $this->get('/board')->assertInertia(fn (Assert $page) => $page
        ->where('lanes.to_apply.0.eligibility', 'eligible')
        ->where('lanes.to_apply.0.assessment_status', 'queued'));
});

it('takes a job the new CV rules out back from To apply, if a rule put it there', function () use ($newCv) {
    $ruleMoved = recordedJob();
    $ownerMoved = recordedJob([], 'likely', 60);
    $ownerMoved->moveTo(Stage::ToApply);
    $newCv();
    Rechecks::start(true);

    foreach ([$ruleMoved, $ownerMoved] as $job) {
        app(AssessmentRecorder::class)->record($job->latestAssessment()->first(),
            readVerdict(['eligibility' => ['verdict' => 'not_eligible'], 'fit_score' => 70]));
    }

    expect($ruleMoved->fresh()->stage)->toBe(Stage::Inbox)->and($ruleMoved->fresh()->skip_reason)->not->toBeNull()
        ->and($ownerMoved->fresh()->stage)->toBe(Stage::ToApply)->and($ownerMoved->fresh()->skip_reason)->toBeNull();
});

it('sends the jobs to Claude Code in the usual batches', function () {
    recordedJob();
    AppSetting::current()->update(['assessment_mode' => AssessmentMode::ClaudeCode]);
    $waiting = Assessments::queue(JobPosting::create(['description' => 'found, not checked yet']));

    expect(Rechecks::start(false))->toBe(2);

    Queue::assertPushed(RunClaudeCodeCheck::class, 1);
    Queue::assertPushed(RunClaudeCodeCheck::class, fn (RunClaudeCodeCheck $job) => in_array(
        $waiting->id, $job->assessmentIds, true)
        && count($job->assessmentIds) === 2 && $job->model === 'claude-haiku-5-5');
    expect(JobAssessment::count())->toBe(3)->and(Rechecks::summary()['left_today'])->toBeNull();
});

it('offers the re-check on the page of the active CV', function () use ($newCv) {
    recordedJob();
    $old = CvVersion::create(['number' => 1, 'label' => 'old', 'text' => 'old CV']);
    $newCv();

    $this->get('/cv/'.CvVersion::where('number', 9)->value('id'))
        ->assertInertia(fn (Assert $page) => $page->where('recheck.outdated', 1));
    $this->get("/cv/{$old->id}")->assertInertia(fn (Assert $page) => $page->where('recheck', null));
});

it('offers the re-check after the owner corrected the skills of the active CV', function () use ($counts) {
    $cv = CvVersion::create(['number' => 9, 'label' => 'EN', 'text' => 'CV', 'skills' => ['PHP'],
        'details' => ['skills' => [['name' => 'PHP', 'level' => 'expert', 'years' => 5]]]]);
    $cv->activate();
    recordedJob();
    $save = fn (string $skills) => $this->put("/cv/{$cv->id}", ['label' => 'EN', 'text' => 'CV', 'skills' => $skills])
        ->assertSessionHasNoErrors();

    $save('PHP');
    expect($counts()['outdated'])->toBe(0);

    $save('PHP, Vue');
    expect($counts()['outdated'])->toBe(1);
});
