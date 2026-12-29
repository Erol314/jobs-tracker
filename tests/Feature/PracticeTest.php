<?php

declare(strict_types=1);

use App\Assessment\AiUse;
use App\Assessment\ClaudeCodeCli;
use App\Assessment\ClaudeGateway;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Enums\Step;
use App\Jobs\MakePracticeQuestions;
use App\Jobs\RunClaudeCodePractice;
use App\Mcp\Servers\JobsTrackerServer;
use App\Mcp\Tools\ListWaitingPracticeSets;
use App\Mcp\Tools\SubmitPracticeQuestions;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\CvVersion;
use App\Models\JobPosting;
use App\Models\PracticeItem;
use App\Models\PracticeSet;
use App\Models\Profile;
use App\Models\User;
use App\Practice\QuestionPrompt;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

function practiceQuestion(array $overrides = []): array
{
    return [
        'skill' => 'Reconciliation',
        'requirement' => 'Bank reconciliations',
        'type' => 'situational',
        'difficulty' => 'medium',
        'question' => 'The bank reconciliation is off by €312 at month end. What do you check first?',
        'why' => 'Whether they have a method, not luck.',
        'points' => ['timing differences', 'bank fees not booked', ' '],
        'reference' => 'Start with outstanding cheques in [the system you used]…',
        ...$overrides,
    ];
}

function practiceJob(): JobPosting
{
    $job = JobPosting::create([
        'title' => 'Junior Accountant',
        'company_id' => Company::create(['name' => 'Novak & Partners', 'normalized_name' => 'novak partners'])->id,
        'description' => 'Month-end close, bank reconciliations, VAT returns.',
        'stage' => 'interviewing',
        'step' => 'technical',
    ]);
    $job->assessments()->create(['model' => 'claude-haiku-5-5', 'status' => 'done', 'data' => ['requirements' => [
        ['text' => 'Bank reconciliations', 'importance' => 'must', 'category' => 'skill', 'match' => 'partial',
            'evidence' => 'helped with reconciliations'],
    ]]]);

    return $job;
}

beforeEach(function () {
    $cv = CvVersion::create(['number' => 2, 'label' => 'EN', 'text' => 'Ana Jović. Accounts assistant, 2 years.']);
    $cv->activate();
    AppSetting::current()->update(['assessment_mode' => AssessmentMode::Api, 'claude_api_key' => 'sk-ant-test']);
    $this->actingAs(User::factory()->create());
});

it('queues a set of questions with the focus, the interview round and the active CV', function () {
    Queue::fake();
    $job = practiceJob();

    $this->post("/jobs/{$job->id}/practice", ['focus' => 'VAT'])->assertRedirect();

    $set = PracticeSet::sole();
    expect($set->status)->toBe(AssessmentStatus::Queued)
        ->and($set->only(['focus', 'model']))->toBe(['focus' => 'VAT', 'model' => 'claude-haiku-5-5'])
        ->and($set->step)->toBe(Step::Technical)
        ->and($set->cv_version_id)->toBe(Profile::current()->active_cv_version_id);
    Queue::assertPushed(MakePracticeQuestions::class, fn (MakePracticeQuestions $j) => $j->practiceSetId === $set->id);
});

it('leaves the round open when the job is not in an interview round', function () {
    Queue::fake();
    $job = practiceJob();
    $job->update(['stage' => 'applied', 'step' => 'acknowledged']);

    $this->post("/jobs/{$job->id}/practice")->assertRedirect();

    expect(PracticeSet::sole()->step)->toBeNull();
});

it('says what is missing instead of queueing', function (array $settings, ?string $cv, string $message) {
    Queue::fake();
    AppSetting::current()->update($settings);
    if ($cv === null) {
        Profile::current()->update(['cv_text' => null]);
    }

    $this->post('/jobs/'.practiceJob()->id.'/practice')->assertInertiaFlash('toast.message', $message);

    expect(PracticeSet::count())->toBe(0);
})->with([
    'no API key' => [['claude_api_key' => null], 'cv', 'Add your Claude API key in Settings → Claude.'],
    'no CV' => [[], null, 'Add your CV first: the questions are made from it.'],
]);

it('asks Claude with the CV, the check, the round, the focus and the questions so far, and keeps only new ones',
    function () {
        $job = practiceJob();
        $old = $job->practiceSets()->create(['model' => 'm', 'status' => 'done']);
        $old->items()->create(['job_posting_id' => $job->id, 'position' => 1, 'skill' => 'VAT', 'type' => 'knowledge',
            'difficulty' => 'easy', 'question' => 'What is input VAT?', 'points' => ['tax paid on purchases']]);
        $set = $job->practiceSets()->create(['model' => 'claude-sonnet-5-5', 'status' => 'queued',
            'step' => 'technical', 'focus' => 'VAT']);

        $this->mock(ClaudeGateway::class)->shouldReceive('structured')->once()
            ->withArgs(fn ($key, $model, $effort, $system, $user, $schema) => $model === 'claude-sonnet-5-5'
                && str_contains($system, 'Never invent') && str_contains($system, 'Accounts assistant, 2 years')
                && str_contains($user, '- [must] Bank reconciliations: CV match partial (helped with reconciliations)')
                && str_contains($user, 'Interview round: technical') && str_contains($user, 'Focus: VAT')
                && str_contains($user, '- What is input VAT?') && str_contains($user, 'VAT returns')
                && $schema === QuestionPrompt::schema())
            ->andReturn(['stop_reason' => 'end_turn', 'data' => ['questions' => [
                practiceQuestion(),
                practiceQuestion(['question' => 'what is INPUT vat']), // already asked, other case and marks
                practiceQuestion(['question' => 'Explain a journal entry.', 'type' => 'trivia']), // unknown type
                practiceQuestion(['question' => 'Walk me through VAT returns.', 'points' => []]), // nothing to grade
                practiceQuestion(['question' => 'Explain accruals to a client.', 'type' => 'explain',
                    'difficulty' => 'brutal', 'skill' => '', 'requirement' => '']),
            ]]]);

        app()->call([new MakePracticeQuestions($set->id), 'handle']);

        expect($set->fresh()->status)->toBe(AssessmentStatus::Done);
        $items = $set->items()->orderBy('position')->get();
        expect($items->pluck('position')->all())->toBe([2, 3])
            ->and($items[0]->points)->toBe(['timing differences', 'bank fees not booked'])
            ->and($items[0]->only(['skill', 'type', 'difficulty']))
            ->toBe(['skill' => 'Reconciliation', 'type' => 'situational', 'difficulty' => 'medium'])
            ->and($items[1]->only(['skill', 'difficulty', 'requirement']))
            ->toBe(['skill' => 'explain', 'difficulty' => 'medium', 'requirement' => null]);
    });

it('marks the set failed when Claude declines or writes nothing usable', function (array $result, string $error) {
    $set = practiceJob()->practiceSets()->create(['model' => 'claude-sonnet-5-5', 'status' => 'queued']);
    $this->mock(ClaudeGateway::class)->shouldReceive('structured')->andReturn($result);

    app()->call([new MakePracticeQuestions($set->id), 'handle']);

    expect($set->fresh()->status)->toBe(AssessmentStatus::Failed)->and($set->fresh()->error)->toBe($error);
})->with([
    'refusal' => [['stop_reason' => 'refusal', 'data' => null], 'Claude declined to write these questions.'],
    'empty' => [['stop_reason' => 'end_turn', 'data' => ['questions' => []]], 'Claude returned no new questions.'],
]);

it('shows the latest set and every question on the job page', function () {
    $job = practiceJob();
    $set = $job->practiceSets()->create(['model' => 'm', 'status' => 'done']);
    $set->items()->create(['job_posting_id' => $job->id, 'position' => 1, 'skill' => 'VAT', 'type' => 'knowledge',
        'difficulty' => 'easy', 'question' => 'What is input VAT?', 'points' => ['tax paid on purchases']]);
    $job->practiceSets()->create(['model' => 'm', 'status' => 'failed',
        'error' => 'Claude returned no new questions.']);

    $this->get("/jobs/{$job->id}")->assertInertia(fn (Assert $page) => $page
        ->where('practice.set.status', 'failed')->where('practice.set.error', 'Claude returned no new questions.')
        ->where('practice.items.0.question', 'What is input VAT?')
        ->where('practice.items.0.points', ['tax paid on purchases']));
});

it('starts Claude Code for the set in Claude Code mode', function () {
    Queue::fake();
    AppSetting::current()->update(['assessment_mode' => AssessmentMode::ClaudeCode, 'claude_api_key' => null]);

    $this->post('/jobs/'.practiceJob()->id.'/practice')->assertRedirect();

    $set = PracticeSet::sole();
    expect($set->status)->toBe(AssessmentStatus::Waiting)->and($set->isRunning())->toBeTrue();
    Queue::assertPushed(RunClaudeCodePractice::class,
        fn (RunClaudeCodePractice $j) => $j->practiceSetId === $set->id && $j->model === 'claude-haiku-5-5');
});

it('gives Claude Code the rules, the CV and the waiting sets, and saves its questions', function () {
    $job = practiceJob();
    $set = $job->practiceSets()->create(['model' => 'claude-code', 'status' => 'waiting', 'focus' => 'VAT']);

    JobsTrackerServer::tool(ListWaitingPracticeSets::class)->assertOk()
        ->assertSee(['Never invent', 'Accounts assistant, 2 years', "practice_set_id: {$set->id}", 'Focus: VAT']);

    JobsTrackerServer::tool(SubmitPracticeQuestions::class, ['practice_set_id' => $set->id,
        'questions' => ['questions' => [['question' => 'no points', 'type' => 'case', 'points' => []]]]])
        ->assertHasErrors(['No question was complete and new']);

    expect($set->fresh()->status)->toBe(AssessmentStatus::Waiting); // Claude Code may try again
    JobsTrackerServer::tool(SubmitPracticeQuestions::class, [
        'practice_set_id' => $set->id, 'questions' => ['questions' => [practiceQuestion()]],
        'model' => 'claude-opus-5-5',
    ])->assertOk()->assertSee(['Saved 1 question(s)', '0 set(s) still waiting']);

    expect($set->fresh()->status)->toBe(AssessmentStatus::Done)
        ->and($set->fresh()->model)->toBe('claude-code · claude-opus-5-5')
        ->and(PracticeItem::sole()->question)->toStartWith('The bank reconciliation');

    JobsTrackerServer::tool(SubmitPracticeQuestions::class, ['practice_set_id' => $set->id,
        'questions' => ['questions' => [practiceQuestion()]]])
        ->assertHasErrors(['is not waiting']);
});

it('marks the set failed when the Claude Code run saves none', function () {
    AppSetting::current()->update(['claude_cli_path' => PHP_BINARY]);
    Process::fake(['*' => claudeCodeResult()]);
    $set = practiceJob()->practiceSets()->create(['model' => 'claude-code', 'status' => 'waiting',
        'run_requested_at' => now()]);

    (new RunClaudeCodePractice($set->id, 'claude-sonnet-5-5'))->handle(app(ClaudeCodeCli::class));

    Process::assertRan(fn (PendingProcess $p) => str_contains($p->input, "practice_set_ids [{$set->id}]")
        && in_array('claude-sonnet-5-5', $p->command, true));
    expect($set->fresh()->status)->toBe(AssessmentStatus::Failed)
        ->and($set->fresh()->error)->toBe('Claude Code finished without saving the questions.');
});

it('holds a set while AI use is paused and starts it on resume', function () {
    Queue::fake();
    AiUse::pause();
    $job = practiceJob();

    $this->post("/jobs/{$job->id}/practice")->assertRedirect();
    Queue::assertNothingPushed();

    AiUse::resume();
    Queue::assertPushed(MakePracticeQuestions::class, 1);
});
