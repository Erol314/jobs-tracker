<?php

declare(strict_types=1);

use App\Activity\BackgroundActivity;
use App\Assessment\AiUse;
use App\Assessment\Assessments;
use App\Enums\AiAction;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Enums\MailStatus;
use App\Jobs\AssessJobPosting;
use App\Models\AiCall;
use App\Models\AppSetting;
use App\Models\CvVersion;
use App\Models\JobBoard;
use App\Models\JobPosting;
use App\Models\MailMessage;
use App\Models\User;
use App\Usage\AiUsage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    AppSetting::current()->update(['claude_api_key' => 'sk-ant-test', 'assessment_mode' => AssessmentMode::Api]);
});

$keys = fn () => array_column(BackgroundActivity::current()['tasks'], 'key');

it('is for signed-in owners only', fn () => $this->getJson('/activity')->assertUnauthorized());

it('says that nothing is going on', function () {
    $this->actingAs(User::factory()->create())->getJson('/activity')->assertOk()
        ->assertJson(['paused' => false, 'tasks' => []])->assertJsonStructure(['version']);
});

it('counts the checks under way and how far they are', function () {
    $first = Assessments::queue(JobPosting::create(['description' => 'one']));
    Assessments::queue(JobPosting::create(['description' => 'two']));
    expect(BackgroundActivity::current()['tasks'])
        ->toBe([['key' => 'checks', 'label' => 'Claude is checking 2 jobs', 'percent' => null]]);

    $first->update(['status' => AssessmentStatus::Done]);
    expect(BackgroundActivity::current()['tasks'])
        ->toBe([['key' => 'checks', 'label' => 'Claude is checking 1 job', 'percent' => 50]]);
});

it('leaves out checks held until tomorrow by the daily limit', function () use ($keys) {
    Assessments::queue(JobPosting::create(['description' => 'one']))
        ->update(['error' => AssessJobPosting::DAILY_LIMIT]);

    expect($keys())->toBe([]);
});

it('leaves out checks held for the Batch API: their answers take up to a day', function () use ($keys) {
    AppSetting::current()->update(['batch_checks' => true]);
    Assessments::queue(JobPosting::create(['description' => 'found']), canWait: true);

    expect($keys())->toBe([]);
});

it('changes its version when an AI call is recorded, for the meter', function () {
    $before = BackgroundActivity::current()['version'];
    AiCall::create(['action' => AiAction::Check, 'via' => AiUsage::API, 'model' => 'claude-haiku-5-5',
        'input_tokens' => 1000, 'output_tokens' => 100]);

    expect(BackgroundActivity::current()['version'])->not->toBe($before);
});

it('counts them again the next day, when their turn has come', function () use ($keys) {
    Assessments::queue(JobPosting::create(['description' => 'one']))
        ->update(['error' => AssessJobPosting::DAILY_LIMIT]);
    $this->travelTo(today()->addDay()->addMinutes(10));

    expect($keys())->toBe(['checks']);
});

it('measures the progress from when the check was asked for, not from when the job was added', function () {
    AppSetting::current()->update(['assessment_mode' => AssessmentMode::ClaudeCode]);
    $old = Assessments::queue(JobPosting::create(['description' => 'waits for the owner']));
    $this->travel(1)->days();
    Assessments::queue(JobPosting::create(['description' => 'checked since']))
        ->update(['status' => AssessmentStatus::Done]);
    $this->travel(1)->days();
    Assessments::runInClaudeCode([$old->id]);

    expect(BackgroundActivity::current()['tasks'])
        ->toBe([['key' => 'checks', 'label' => 'Claude is checking 1 job', 'percent' => null]]);
});

it('notices that nobody works through the queue', function () {
    config(['queue.default' => 'database']);
    Assessments::queue(JobPosting::create(['description' => 'one']));
    $row = ['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'created_at' => now()->timestamp];
    DB::table('jobs')->insert([...$row, 'reserved_at' => null, 'available_at' => now()->timestamp]);
    $before = BackgroundActivity::current();
    expect($before['stalled'])->toBeFalse();

    $this->travel(30)->seconds();
    $now = BackgroundActivity::current();
    expect($now['stalled'])->toBeTrue()->and($now['version'])->not->toBe($before['version']);

    DB::table('jobs')->insert([...$row, 'reserved_at' => now()->timestamp, 'available_at' => now()->timestamp]);
    expect(BackgroundActivity::current()['stalled'])->toBeFalse(); // busy with something else
});

it('shows a board being fetched with its progress', function () {
    JobBoard::for('remotive')->setStatus(JobBoard::RUNNING, 'Downloading the Remotive feed', 40);

    expect(BackgroundActivity::current()['tasks'])
        ->toBe([['key' => 'board:remotive', 'label' => 'Remotive: Downloading the Remotive feed', 'percent' => 40]]);
});

it('shows replies and the CV being read, but no AI work while paused', function () use ($keys) {
    MailMessage::factory()->create(['status' => MailStatus::Queued]);
    CvVersion::create(['number' => 1, 'label' => 'EN', 'text' => 'PHP'])->activate();
    JobBoard::for('remotive')->setStatus(JobBoard::RUNNING, 'Downloading', 10);
    expect($keys())->toBe(['board:remotive', 'cv', 'replies']);

    AiUse::pause();
    expect($keys())->toBe(['board:remotive']);
});

it('goes from reading the CV to picking its keywords', function () use ($keys) {
    $cv = CvVersion::create(['number' => 1, 'label' => 'EN', 'text' => 'PHP']);
    $cv->activate();
    $cv->update(['details' => ['skills' => []]]);
    expect($keys())->toBe(['keywords']);

    $cv->update(['keyword_suggestions' => ['must_have' => []]]);
    expect($keys())->toBe([]);
});

it('stops saying the CV is being read when that has clearly failed', function () use ($keys) {
    CvVersion::create(['number' => 1, 'label' => 'EN', 'text' => 'PHP'])->activate();
    $this->travel(6)->minutes();

    expect($keys())->toBe([]);
});

it('changes its version when a page would show something new, and only then', function () {
    $a = Assessments::queue(JobPosting::create(['description' => 'one']));
    JobBoard::for('remotive')->setStatus(JobBoard::RUNNING, 'step 1', 10);
    $before = BackgroundActivity::current()['version'];

    JobBoard::for('remotive')->setStatus(JobBoard::RUNNING, 'step 2', 60);
    expect(BackgroundActivity::current()['version'])->toBe($before);

    $a->update(['status' => AssessmentStatus::Done]);
    expect(BackgroundActivity::current()['version'])->not->toBe($before);
});

it('changes its version when AI use is paused or a run has been given up', function () {
    AppSetting::current()->update(['assessment_mode' => AssessmentMode::ClaudeCode]);
    Assessments::queue(JobPosting::create(['description' => 'one']));
    Assessments::runInClaudeCode();
    $version = fn () => BackgroundActivity::current()['version'];
    $running = $version();

    AiUse::pause();
    expect($version())->not->toBe($running);
    AppSetting::current()->update(['ai_paused_at' => null]);
    expect($version())->toBe($running);

    $this->travel(31)->minutes();
    expect($version())->not->toBe($running);
});

it('does not use up the message meant for the next page', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['_flash' => ['new' => [], 'old' => ['note']], 'note' => 'saved'])
        ->getJson('/activity')->assertOk()->assertSessionHas('note', 'saved');
});

it('stays small: a handful of queries', function () {
    foreach (range(1, 5) as $i) {
        Assessments::queue(JobPosting::create(['description' => "job {$i}"]));
    }
    DB::enableQueryLog();
    BackgroundActivity::current();

    expect(count(DB::getQueryLog()))->toBeLessThan(20);
});
