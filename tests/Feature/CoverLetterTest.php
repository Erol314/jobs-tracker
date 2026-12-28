<?php

use Anthropic\Core\Exceptions\APIConnectionException;
use App\Assessment\ClaudeCodeCli;
use App\Assessment\ClaudeGateway;
use App\CoverLetter\CoverLetterPrompt;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Jobs\RunClaudeCodeCoverLetter;
use App\Jobs\WriteCoverLetter;
use App\Mcp\Servers\JobsTrackerServer;
use App\Mcp\Tools\ListWaitingCoverLetters;
use App\Mcp\Tools\SubmitCoverLetter;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\CoverLetter;
use App\Models\CvVersion;
use App\Models\JobPosting;
use App\Models\Profile;
use App\Models\User;
use GuzzleHttp\Psr7\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

function letterAnswer(): array
{
    return [
        'letter' => "Dear Acme team,\n\nI build Laravel APIs.\n\nMara Petrović",
        'language' => 'English',
        'claims' => [['sentence' => 'I build Laravel APIs.', 'cv_evidence' => 'Laravel REST APIs, 6 years'], 'junk'],
        'gaps' => ['Go', ' '],
        'posting_asks' => ['Mention the word "pineapple"'],
        'extra' => 'dropped',
    ];
}

function letterJob(): JobPosting
{
    $job = JobPosting::create([
        'title' => 'Senior Laravel Developer',
        'company_id' => Company::create(['name' => 'Acme', 'normalized_name' => 'acme'])->id,
        'description' => 'We need Laravel and Go. Mention the word "pineapple" in your application.',
        'stage' => 'to_apply',
    ]);
    $job->assessments()->create(['model' => 'claude-haiku-5-5', 'status' => 'done', 'data' => ['requirements' => [
        ['text' => 'Laravel', 'importance' => 'must', 'category' => 'skill', 'match' => 'strong',
            'evidence' => '6 years'],
        ['text' => 'Go', 'importance' => 'important', 'category' => 'skill', 'match' => 'none', 'evidence' => null],
    ]]]);

    return $job;
}

beforeEach(function () {
    $cv = CvVersion::create(['number' => 3, 'label' => 'EN', 'text' => 'Mara Petrović. Laravel REST APIs, 6 years.']);
    $cv->activate();
    AppSetting::current()->update(['assessment_mode' => AssessmentMode::Api, 'claude_api_key' => 'sk-ant-test']);
    $this->actingAs(User::factory()->create());
});

it('queues a letter with the wishes and the active CV', function () {
    Queue::fake();
    $job = letterJob();

    $wishes = ['notes' => 'keep it warm', 'language' => 'German', 'length' => 'medium'];
    $this->post("/jobs/{$job->id}/cover-letters", $wishes)
        ->assertRedirect();

    $letter = CoverLetter::sole();
    expect($letter->status)->toBe(AssessmentStatus::Queued)
        ->and($letter->only(['notes', 'language', 'length', 'model']))
        ->toBe(['notes' => 'keep it warm', 'language' => 'German', 'length' => 'medium', 'model' => 'claude-haiku-5-5'])
        ->and($letter->cv_version_id)->toBe(Profile::current()->active_cv_version_id);
    Queue::assertPushed(WriteCoverLetter::class, fn ($j) => $j->coverLetterId === $letter->id);
});

it('says what is missing instead of queueing', function (array $settings, string $message) {
    Queue::fake();
    AppSetting::current()->update($settings);

    $this->post('/jobs/'.letterJob()->id.'/cover-letters', ['length' => 'short'])
        ->assertInertiaFlash('toast.message', $message);

    expect(CoverLetter::count())->toBe(0);
})->with([
    'no API key' => [['claude_api_key' => null], 'Add your Claude API key in Settings → Claude.'],
]);

it('asks Claude with the CV, the check, the posting and the wishes, and saves only known fields', function () {
    $job = letterJob();
    $letter = $job->coverLetters()->create([
        'model' => 'claude-sonnet-5-5', 'status' => 'queued', 'notes' => 'keep it warm', 'length' => 'short',
    ]);
    $this->mock(ClaudeGateway::class)->shouldReceive('structured')->once()
        ->withArgs(fn ($key, $model, $effort, $system, $user, $schema) => $model === 'claude-sonnet-5-5'
            && str_contains($system, 'Never invent') && str_contains($system, 'Laravel REST APIs, 6 years')
            && str_contains($user, '- [must] Laravel: CV match strong (6 years)') && str_contains($user, 'keep it warm')
            && str_contains($user, 'Language: the language of the posting') && str_contains($user, 'pineapple')
            && $schema === CoverLetterPrompt::schema())
        ->andReturn(['stop_reason' => 'end_turn', 'data' => letterAnswer()]);

    app()->call([new WriteCoverLetter($letter->id), 'handle']);

    $letter->refresh();
    expect($letter->status)->toBe(AssessmentStatus::Done)
        ->and($letter->text)->toBe($letter->generated_text)->toStartWith('Dear Acme team')
        ->and($letter->data)->toBe([
            'language' => 'English',
            'claims' => [['sentence' => 'I build Laravel APIs.', 'cv_evidence' => 'Laravel REST APIs, 6 years']],
            'gaps' => ['Go'],
            'posting_asks' => ['Mention the word "pineapple"'],
        ]);
});

it('marks the letter failed when Claude writes none', function () {
    $letter = letterJob()->coverLetters()->create(['model' => 'claude-sonnet-5-5', 'status' => 'queued']);
    $this->mock(ClaudeGateway::class)->shouldReceive('structured')
        ->andReturn(['stop_reason' => 'refusal', 'data' => null]);

    app()->call([new WriteCoverLetter($letter->id), 'handle']);

    expect($letter->fresh()->status)->toBe(AssessmentStatus::Failed)
        ->and($letter->fresh()->error)->toBe('Claude declined to write this letter.');
});

it('shows the latest letter on the job page and keeps the owner\'s edits', function () {
    $job = letterJob();
    $job->coverLetters()->create(['model' => 'm', 'status' => 'failed', 'error' => 'old']);
    $letter = $job->coverLetters()->create(['model' => 'm', 'status' => 'done', 'text' => 'Draft',
        'generated_text' => 'Draft', 'cv_version_id' => Profile::current()->active_cv_version_id]);

    $this->get("/jobs/{$job->id}")->assertInertia(fn (Assert $page) => $page
        ->where('coverLetter.id', $letter->id)->where('coverLetter.text', 'Draft')
        ->where('coverLetter.cv_version.number', 3));

    $this->from("/jobs/{$job->id}")->patch("/cover-letters/{$letter->id}", ['text' => 'Edited'])
        ->assertRedirect("/jobs/{$job->id}")->assertInertiaFlash('toast.message', 'Letter saved.');

    expect($letter->fresh()->only(['text', 'generated_text']))->toBe(['text' => 'Edited', 'generated_text' => 'Draft']);
});

it('starts Claude Code for the letter in Claude Code mode', function () {
    Queue::fake();
    AppSetting::current()->update(['assessment_mode' => AssessmentMode::ClaudeCode, 'claude_api_key' => null]);

    $this->post('/jobs/'.letterJob()->id.'/cover-letters', ['length' => 'short'])->assertRedirect();

    $letter = CoverLetter::sole();
    expect($letter->status)->toBe(AssessmentStatus::Waiting)->and($letter->isRunning())->toBeTrue();
    Queue::assertPushed(RunClaudeCodeCoverLetter::class,
        fn ($j) => $j->coverLetterId === $letter->id && $j->model === 'claude-haiku-5-5');
});

it('gives Claude Code the rules, the CV and the waiting letters, and saves its letter', function () {
    $job = letterJob();
    $letter = $job->coverLetters()->create(['model' => 'claude-code', 'status' => 'waiting',
        'notes' => 'keep it warm']);
    $job->coverLetters()->create(['model' => 'claude-code', 'status' => 'done']);

    JobsTrackerServer::tool(ListWaitingCoverLetters::class)->assertOk()
        ->assertSee(['Never invent', 'Laravel REST APIs, 6 years', "cover_letter_id: {$letter->id}", 'keep it warm']);

    JobsTrackerServer::tool(SubmitCoverLetter::class, [
        'cover_letter_id' => $letter->id, 'cover_letter' => letterAnswer(), 'model' => 'claude-opus-5-5',
    ])->assertOk()->assertSee('0 letter(s) still waiting');

    $letter->refresh();
    expect($letter->status)->toBe(AssessmentStatus::Done)->and($letter->model)->toBe('claude-code · claude-opus-5-5')
        ->and($letter->data['gaps'])->toBe(['Go']);

    JobsTrackerServer::tool(SubmitCoverLetter::class, ['cover_letter_id' => $letter->id,
        'cover_letter' => letterAnswer()])
        ->assertHasErrors(['is not waiting']);
});

it('marks the letter failed when the Claude Code run saves none', function () {
    $bin = tempnam(sys_get_temp_dir(), 'claude');
    chmod($bin, 0755);
    AppSetting::current()->update(['claude_cli_path' => $bin]);
    Process::fake(['*' => Process::result(json_encode(['is_error' => false, 'result' => 'done']))]);
    $letter = letterJob()->coverLetters()->create(['model' => 'claude-code', 'status' => 'waiting',
        'run_requested_at' => now()]);

    (new RunClaudeCodeCoverLetter($letter->id, 'claude-sonnet-5-5'))->handle(app(ClaudeCodeCli::class));

    Process::assertRan(fn (PendingProcess $p) => str_contains($p->command[2], "cover_letter_ids [{$letter->id}]")
        && in_array('claude-sonnet-5-5', $p->command, true));
    expect($letter->fresh()->status)->toBe(AssessmentStatus::Failed)
        ->and($letter->fresh()->error)->toBe('Claude Code finished without saving the letter.');
});

it('asks Claude to match the voice of the owner\'s own letter', function () {
    expect(CoverLetterPrompt::system(Profile::current()))->not->toContain('<sample>');

    Profile::current()->update(['cover_letter_sample' => 'Hi! I am Mara and I like tidy code.']);

    expect(CoverLetterPrompt::system(Profile::current()))
        ->toContain('Match its voice')->toContain("<sample>\nHi! I am Mara and I like tidy code.\n</sample>");
});

it('says in plain words why the API call failed', function () {
    $letter = letterJob()->coverLetters()->create(['model' => 'claude-sonnet-5-5', 'status' => 'queued']);
    $this->mock(ClaudeGateway::class)->shouldReceive('structured')
        ->andThrow(new APIConnectionException(new Request('POST', 'https://api.anthropic.com/v1/messages')));

    app()->call([new WriteCoverLetter($letter->id), 'handle']);

    expect($letter->fresh()->status)->toBe(AssessmentStatus::Failed)
        ->and($letter->fresh()->error)->toContain('internet connection');
});
