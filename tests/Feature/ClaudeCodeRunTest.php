<?php

declare(strict_types=1);

use App\Assessment\AiUse;
use App\Assessment\Assessments;
use App\Assessment\ClaudeCodeCli;
use App\Enums\AiAction;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Jobs\AssessJobPosting;
use App\Jobs\RunClaudeCodeCheck;
use App\Mcp\Servers\JobsTrackerServer;
use App\Mcp\Tools\ListWaitingJobs;
use App\Models\AiCall;
use App\Models\AppSetting;
use App\Models\JobAssessment;
use App\Models\JobPosting;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

/** A program that is there on every system, so the runner has a path to run (the process itself is faked). */
function fakeClaudeBinary(): string
{
    AppSetting::current()->update(['claude_cli_path' => PHP_BINARY]);

    return PHP_BINARY;
}

beforeEach(function () {
    Profile::current()->update(['residence_country' => 'RS', 'cv_text' => 'Senior PHP developer, Laravel and Vue']);
    $this->actingAs(User::factory()->create());
});

/**
 * The argument after $flag in a command line, or null when the flag is missing.
 *
 * @param  array<array-key, string>  $command
 */
function argAfter(array $command, string $flag): ?string
{
    $i = array_search($flag, $command, true);

    return is_int($i) ? ($command[$i + 1] ?? null) : null;
}

it('starts Claude Code on a job added by hand', function () {
    Queue::fake();

    $this->post('/jobs', ['text' => 'Senior PHP developer, remote, contractors welcome.']);

    $a = JobAssessment::sole();
    expect($a->status)->toBe(AssessmentStatus::Waiting)->and($a->run_requested_at)->not->toBeNull();
    Queue::assertPushed(RunClaudeCodeCheck::class, fn (RunClaudeCodeCheck $job) => $job->assessmentIds === [$a->id]
        && $job->model === 'claude-haiku-5-5');
});

it('leaves a job added by hand waiting when auto-check is off', function () {
    Queue::fake();
    AppSetting::current()->update(['auto_check_new_jobs' => false]);

    $this->post('/jobs', ['text' => 'Senior PHP developer, remote.']);

    expect(JobAssessment::sole()->run_requested_at)->toBeNull();
    Queue::assertNotPushed(RunClaudeCodeCheck::class);
});

it('checks a waiting job when Check now is pressed', function () {
    Queue::fake();
    $job = JobPosting::create(['description' => 'Laravel role']);
    $a = Assessments::queue($job);
    $a->update(['error' => 'an old failure']);

    $this->post("/jobs/{$job->id}/check-now")->assertRedirect();

    expect($a->fresh()->run_requested_at)->not->toBeNull()->and($a->fresh()->error)->toBeNull();
    Queue::assertPushed(RunClaudeCodeCheck::class, fn (RunClaudeCodeCheck $j) => $j->assessmentIds === [$a->id]);
    $this->get("/jobs/{$job->id}")->assertInertia(fn (Assert $page) => $page->where('assessments.0.running', true));
});

it('runs Check again in Claude Code at once, with the re-check model', function () {
    Queue::fake();
    $job = JobPosting::create(['description' => 'Laravel role']);

    $this->post("/jobs/{$job->id}/recheck", ['model' => 'recheck']);

    Queue::assertPushed(RunClaudeCodeCheck::class, fn (RunClaudeCodeCheck $j) => $j->model === 'claude-opus-5-5');
});

it('starts nothing in API mode, where the worker checks every job anyway', function () {
    Queue::fake();
    AppSetting::current()->update(['assessment_mode' => AssessmentMode::Api, 'claude_api_key' => 'sk-ant-x']);

    $this->post('/jobs', ['text' => 'Senior PHP developer, remote.']);

    Queue::assertNotPushed(RunClaudeCodeCheck::class);
});

it('runs Claude Code headless with only the jobs-tracker tools, for only the asked jobs', function () {
    $bin = fakeClaudeBinary();
    Process::fake(['*' => claudeCodeResult()]);
    $a = Assessments::queue(JobPosting::create(['description' => 'Laravel role']));
    $a->update(['run_requested_at' => now()]);

    (new RunClaudeCodeCheck([$a->id], 'claude-opus-5-5'))->handle(app(ClaudeCodeCli::class));

    Process::assertRan(function (PendingProcess $p) use ($bin, $a) {
        $c = $p->command;

        return $c[0] === $bin
            && str_contains($p->input, "assessment_ids [{$a->id}]")
            && in_array('--strict-mcp-config', $c, true)
            && argAfter($c, '--tools') === ''
            && argAfter($c, '--allowedTools') === 'mcp__jobs-tracker'
            && argAfter($c, '--model') === 'claude-opus-5-5'
            && str_contains(argAfter($c, '--mcp-config') ?? '', 'mcp:start');
    });
});

it('says on the job why a run left it unchecked', function () {
    fakeClaudeBinary();
    Process::fake(['*' => claudeCodeResult('Not logged in · Please run /login', isError: true)]);
    $a = Assessments::queue(JobPosting::create(['description' => 'Laravel role']));
    $a->update(['run_requested_at' => now()]);

    (new RunClaudeCodeCheck([$a->id]))->handle(app(ClaudeCodeCli::class));

    $a->refresh();
    expect($a->status)->toBe(AssessmentStatus::Waiting)
        ->and($a->run_requested_at)->toBeNull()
        ->and($a->error)->toContain('Not logged in');
});

it('reports a missing program instead of running anything', function () {
    Process::fake();
    AppSetting::current()->update(['claude_cli_path' => '/nonexistent/claude']);
    $a = Assessments::queue(JobPosting::create(['description' => 'Laravel role']));
    $a->update(['run_requested_at' => now()]);

    (new RunClaudeCodeCheck([$a->id]))->handle(app(ClaudeCodeCli::class));

    expect($a->fresh()->error)->toContain('does not point to a program');
    Process::assertNothingRan();
});

it('runs the claude.cmd that npm installs on Windows', function () {
    $path = storage_path('framework/testing/claude.cmd');
    File::ensureDirectoryExists(dirname($path));
    File::put($path, '@echo off');
    AppSetting::current()->update(['claude_cli_path' => $path]);

    expect(app(ClaudeCodeCli::class)->binary())->toBe($path);
    File::delete($path);
})->skip(! windows_os(), 'only Windows runs files by their name');

it('skips a run whose jobs an earlier run already checked', function () {
    fakeClaudeBinary();
    Process::fake();
    $a = Assessments::queue(JobPosting::create(['description' => 'Laravel role']));
    $a->update(['status' => AssessmentStatus::Done, 'run_requested_at' => now()]);

    (new RunClaudeCodeCheck([$a->id]))->handle(app(ClaudeCodeCli::class));

    Process::assertNothingRan();
});

it('lists only the asked waiting jobs to Claude Code', function () {
    Assessments::queue(JobPosting::create(['description' => 'first job']));
    $b = Assessments::queue(JobPosting::create(['description' => 'second job']));

    JobsTrackerServer::tool(ListWaitingJobs::class, ['assessment_ids' => [$b->id]])
        ->assertOk()->assertSee('second job')->assertDontSee('first job');
});

it('checks every waiting job from the settings page', function () {
    Queue::fake();
    Assessments::queue(JobPosting::create(['description' => 'first job']));
    Assessments::queue(JobPosting::create(['description' => 'second job']));

    $this->post('/settings/claude/check-waiting')->assertRedirect();

    expect(JobAssessment::whereNotNull('run_requested_at')->count())->toBe(2);
    Queue::assertPushed(RunClaudeCodeCheck::class, fn (RunClaudeCodeCheck $j) => count($j->assessmentIds) === 2);
});

it('splits many waiting jobs into runs of the batch size, 20 by default', function () {
    Queue::fake();
    $ids = collect(range(1, 45))
        ->map(fn ($i) => Assessments::queue(JobPosting::create(['description' => "job {$i}"]))->id);

    expect(Assessments::runInClaudeCode())->toBe(45);

    $batches = [];
    Queue::assertPushed(RunClaudeCodeCheck::class, function (RunClaudeCodeCheck $j) use (&$batches) {
        $batches[] = $j->assessmentIds;

        return true;
    });
    expect(array_map(count(...), $batches))->toBe([20, 20, 5])
        ->and(array_merge(...$batches))->toBe($ids->all());
});

it('marks a queued batch as started when its run begins', function () {
    fakeClaudeBinary();
    $a = Assessments::queue(JobPosting::create(['description' => 'job']));
    $a->update(['run_requested_at' => now()->subHour()]);
    $duringRun = null;
    Process::fake(function () use ($a, &$duringRun) {
        $duringRun = $a->fresh()->run_requested_at;

        return claudeCodeResult();
    });

    (new RunClaudeCodeCheck([$a->id]))->handle(app(ClaudeCodeCli::class));

    expect($duringRun->gt(now()->subMinute()))->toBeTrue();
});

it('splits a long list into runs that can finish in time', function () {
    Queue::fake();
    foreach (range(1, 60) as $i) {
        Assessments::queue(JobPosting::create(['description' => "job {$i}"]));
    }

    expect(Assessments::runInClaudeCode())->toBe(60);

    Queue::assertPushed(RunClaudeCodeCheck::class, 3);
    $ids = Queue::pushed(RunClaudeCodeCheck::class)->flatMap(fn ($j) => $j->assessmentIds);
    expect($ids->unique()->count())->toBe(60);
});

it('does not give up on jobs that wait in line behind a long run', function () {
    fakeClaudeBinary();
    Process::fake(['*' => Process::result(json_encode(['is_error' => false, 'result' => 'done']))]);
    [$first, $second] = array_map(fn (string $text) => Assessments::queue(JobPosting::create(['description' => $text])),
        ['first', 'second']);
    Queue::fake();
    Assessments::runInClaudeCode();

    $this->travel(20)->minutes();
    (new RunClaudeCodeCheck([$first->id]))->handle(app(ClaudeCodeCli::class));
    $this->travel(20)->minutes();
    expect($second->fresh()->isRunning())->toBeTrue();

    $this->travel(11)->minutes(); // no sign of life for more than half an hour
    expect($second->fresh()->isRunning())->toBeFalse();
});

it('does not try again on its own what a run could not check', function () {
    fakeClaudeBinary();
    Process::fake();
    $a = Assessments::queue(JobPosting::create(['description' => 'Laravel role']));
    $a->update(['error' => 'Claude Code stopped: Not logged in']);

    (new RunClaudeCodeCheck([$a->id]))->handle(app(ClaudeCodeCli::class));

    Process::assertNothingRan();
});

it('takes over the checks the API still had to do', function () {
    AppSetting::current()->update(['assessment_mode' => AssessmentMode::Api, 'claude_api_key' => 'sk-ant-x']);
    Queue::fake();
    $a = Assessments::queue(JobPosting::create(['description' => 'Laravel role']));
    AiUse::pause();

    $this->put('/settings/claude', [
        'default_model' => 'claude-haiku-5-5', 'recheck_model' => 'claude-opus-5-5', 'max_assessments_per_day' => 150,
        'assessment_mode' => 'claude_code',
    ])->assertSessionHasNoErrors();
    expect($a->fresh()->status)->toBe(AssessmentStatus::Waiting);
    Queue::assertNotPushed(RunClaudeCodeCheck::class);

    Queue::fake();
    AiUse::resume();
    Queue::assertPushed(RunClaudeCodeCheck::class, fn ($j) => $j->assessmentIds === [$a->id]);
    Queue::assertNotPushed(AssessJobPosting::class);
});

it('saves the Claude Code path and the auto-check choice', function () {
    $this->put('/settings/claude', [
        'default_model' => 'claude-haiku-5-5', 'recheck_model' => 'claude-opus-5-5', 'max_assessments_per_day' => 150,
        'assessment_mode' => 'claude_code', 'claude_cli_path' => '/opt/claude', 'auto_check_new_jobs' => false,
    ])->assertSessionHasNoErrors();

    $s = AppSetting::current();
    expect($s->claude_cli_path)->toBe('/opt/claude')->and($s->auto_check_new_jobs)->toBeFalse();
});

it('runs Claude Code in batches of the size set in Claude settings', function () {
    Queue::fake();
    $this->put('/settings/claude', [
        'default_model' => 'claude-haiku-5-5', 'recheck_model' => 'claude-opus-5-5', 'max_assessments_per_day' => 150,
        'assessment_mode' => 'claude_code', 'claude_code_batch_size' => 3,
    ])->assertSessionHasNoErrors();
    collect(range(1, 7))->each(fn ($i) => Assessments::queue(JobPosting::create(['description' => "job {$i}"])));

    Assessments::runInClaudeCode();

    $sizes = [];
    Queue::assertPushed(RunClaudeCodeCheck::class, function (RunClaudeCodeCheck $j) use (&$sizes) {
        $sizes[] = count($j->assessmentIds);

        return true;
    });
    expect($sizes)->toBe([3, 3, 1]);
});

it('keeps the batch size between 1 and 50', function (int $size) {
    $this->put('/settings/claude', [
        'default_model' => 'claude-haiku-5-5', 'recheck_model' => 'claude-opus-5-5', 'max_assessments_per_day' => 150,
        'assessment_mode' => 'claude_code', 'claude_code_batch_size' => $size,
    ])->assertSessionHasErrors('claude_code_batch_size');
})->with([0, 51]);

it('splits a run\'s tokens between its jobs, by board, and tells a re-check from a check or a retry', function () {
    fakeClaudeBinary();
    Process::fake(['*' => Process::result(json_encode([
        'is_error' => false, 'result' => 'done', 'total_cost_usd' => 0.3,
        'modelUsage' => [
            'claude-opus-5-5' => ['inputTokens' => 1001, 'outputTokens' => 400, 'cacheReadInputTokens' => 50,
                'cacheCreationInputTokens' => 0, 'costUSD' => 0.29],
            'claude-haiku-5-5' => ['inputTokens' => 100, 'outputTokens' => 10, 'costUSD' => 0.01],
        ],
    ]))]);
    $old = JobPosting::create(['description' => 'Laravel role', 'source' => 'remotive']);
    $old->assessments()->create(['model' => 'claude-haiku-5-5', 'status' => AssessmentStatus::Done]);
    $again = Assessments::queue($old);
    $first = Assessments::queue(JobPosting::create(['description' => 'Vue role', 'source' => 'greenhouse']));
    $failed = JobPosting::create(['description' => 'PHP role', 'source' => 'remotive']);
    $failed->assessments()->create(['model' => 'claude-haiku-5-5', 'status' => AssessmentStatus::Failed]);
    $retry = Assessments::queue($failed);

    (new RunClaudeCodeCheck([$again->id, $first->id, $retry->id], 'claude-opus-5-5'))
        ->handle(app(ClaudeCodeCli::class));

    $rows = AiCall::orderBy('id')->get();
    expect($rows->pluck('action')->all())->toBe([AiAction::Recheck, AiAction::Check, AiAction::Check])
        ->and($rows->pluck('source')->all())->toBe(['remotive', 'greenhouse', 'remotive'])
        ->and($rows->pluck('via')->unique()->all())->toBe(['claude_code'])
        ->and($rows->pluck('model')->unique()->all())->toBe(['claude-opus-5-5'])
        ->and($rows->sum('input_tokens'))->toBe(1101)
        ->and($rows->sum('cost_usd'))->toEqualWithDelta(0.3, 1e-9)
        ->and($rows->pluck('shared_by')->unique()->all())->toBe([3]);
});
