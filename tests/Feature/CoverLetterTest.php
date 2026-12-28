<?php

use App\Assessment\ClaudeGateway;
use App\CoverLetter\CoverLetterPrompt;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Jobs\WriteCoverLetter;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\CoverLetter;
use App\Models\CvVersion;
use App\Models\JobPosting;
use App\Models\Profile;
use App\Models\User;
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
