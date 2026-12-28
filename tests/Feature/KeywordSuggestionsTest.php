<?php

use App\Ai\LlmGateway;
use App\Cv\CvExtraction;
use App\Cv\KeywordSuggestions;
use App\Enums\AssessmentMode;
use App\Jobs\ExtractCv;
use App\Jobs\SuggestKeywords;
use App\Mcp\Prompts\CheckJobs;
use App\Mcp\Servers\JobsTrackerServer;
use App\Mcp\Tools\GetCv;
use App\Mcp\Tools\SaveKeywordSuggestions;
use App\Models\AppSetting;
use App\Models\CvVersion;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

function keywordAnswer(): array
{
    return [
        'must_have' => [['keyword' => 'Livewire', 'reason' => 'Laravel front end'], ['keyword' => 'API Platform', 'reason' => 'Symfony APIs']],
        'too_broad' => [['keyword' => 'Vue', 'reason' => 'also in frontend-only jobs'], ['keyword' => 'Docker', 'reason' => 'DevOps jobs']],
        'must_not' => [['keyword' => 'Drupal', 'reason' => 'no CMS work in the CV']],
    ];
}

function cvWithDetails(): CvVersion
{
    $v = CvVersion::create(['number' => 1, 'label' => 'EN', 'text' => 'Senior PHP developer, Laravel, Symfony, Vue']);
    $v->update(['details' => CvExtraction::normalize([
        'target_roles' => ['Senior Backend PHP Developer'],
        'skills' => [['name' => 'PHP', 'category' => 'backend', 'level' => 'core'], ['name' => 'Vue', 'category' => 'frontend', 'level' => 'core']],
    ])]);
    $v->activate();

    return $v;
}

beforeEach(function () {
    Queue::fake();
    Profile::current()->update(['must_have_keywords' => ['php'], 'must_not_keywords' => ['wordpress']]);
});

it('cleans what Claude suggests: one list per keyword, no commas, capped', function () {
    $s = KeywordSuggestions::normalize([
        'must_have' => [
            ['keyword' => ' Livewire ', 'reason' => ' Laravel UI '],
            ['keyword' => 'Laminas, Zend', 'reason' => ''],
            ['keyword' => 'livewire', 'reason' => 'duplicate'],
            ['keyword' => str_repeat('x', 41), 'reason' => 'too long'],
            'not an object',
        ],
        'too_broad' => [['keyword' => 'LIVEWIRE', 'reason' => 'already must-have'], ['keyword' => 'Vue']],
        'must_not' => array_fill(0, 15, ['keyword' => 'x', 'reason' => 'y']),
    ]);

    expect($s['must_have'])->toBe([
        ['keyword' => 'Livewire', 'reason' => 'Laravel UI'],
        ['keyword' => 'Laminas Zend', 'reason' => null],
    ])
        ->and($s['too_broad'])->toBe([['keyword' => 'Vue', 'reason' => null]])
        ->and($s['must_not'])->toHaveCount(1)
        ->and(KeywordSuggestions::normalize([]))->toBe(['must_have' => [], 'too_broad' => [], 'must_not' => []]);
});

it('asks Claude with the CV details and the keywords in use', function () {
    $v = cvWithDetails();
    $settings = AppSetting::current();
    $settings->activeProvider->update(['api_key' => 'sk-ant-test']);
    $settings->update(['assessment_mode' => AssessmentMode::Api]);
    $this->mock(LlmGateway::class)->shouldReceive('structured')->once()
        ->withArgs(fn ($model, $effort, $system, $user) => str_contains($user, 'PHP (core, backend)')
            && str_contains($user, '"wordpress"') && str_contains($system, 'must_not'))
        ->andReturn(['status' => 'ok', 'stop_reason' => 'end_turn', 'data' => keywordAnswer()]);

    $this->actingAs(User::factory()->create())->post('/job-profile/keyword-suggestions')
        ->assertRedirect('/job-profile')->assertInertiaFlash('toast.type', 'success');

    expect(array_column($v->fresh()->keyword_suggestions['must_have'], 'keyword'))->toBe(['Livewire', 'API Platform']);
});

it('reports a failed API call without losing the page', function () {
    cvWithDetails();
    $settings = AppSetting::current();
    $settings->activeProvider->update(['api_key' => 'sk-ant-test']);
    $settings->update(['assessment_mode' => AssessmentMode::Api]);
    $this->mock(LlmGateway::class)->shouldReceive('structured')->andThrow(new RuntimeException('overloaded'));

    $this->actingAs(User::factory()->create())->post('/job-profile/keyword-suggestions')
        ->assertRedirect('/job-profile')->assertInertiaFlash('toast.type', 'error');
});

it('leaves new suggestions to the next check in agent CLI mode', function () {
    $v = cvWithDetails();
    KeywordSuggestions::save($v, keywordAnswer());

    $this->actingAs(User::factory()->create())->post('/job-profile/keyword-suggestions')
        ->assertRedirect('/job-profile')
        ->assertInertiaFlash('toast.message', 'AI will suggest keywords at the next job check.');

    expect($v->fresh()->keyword_suggestions)->toBeNull();
});

it('needs the CV read first', function () {
    CvVersion::create(['number' => 1, 'label' => 'EN', 'text' => 'PHP'])->activate();

    $this->actingAs(User::factory()->create())->post('/job-profile/keyword-suggestions')
        ->assertInertiaFlash('toast.type', 'error');
});

it('lets Claude Code write the suggestions through MCP', function () {
    $v = cvWithDetails();

    JobsTrackerServer::tool(GetCv::class)->assertOk()
        ->assertSee(['"keyword_suggestions": null', 'how_to_suggest_keywords', 'save-keyword-suggestions', 'wordpress']);
    JobsTrackerServer::tool(SaveKeywordSuggestions::class, ['cv_version_id' => $v->id, 'suggestions' => keywordAnswer()])
        ->assertOk()->assertSee(['2 must-have (Livewire, API Platform)', '1 must-not (Drupal)']);
    JobsTrackerServer::tool(SaveKeywordSuggestions::class, ['cv_version_id' => 999, 'suggestions' => keywordAnswer()])->assertHasErrors();
    JobsTrackerServer::prompt(CheckJobs::class)->assertSee('save-keyword-suggestions');

    expect($v->fresh()->keyword_suggestions['too_broad'][0]['keyword'])->toBe('Vue');
});

it('drops stale suggestions when the CV is read again, and asks again with the API', function () {
    $v = cvWithDetails();
    KeywordSuggestions::save($v, keywordAnswer());
    $settings = AppSetting::current();
    $settings->activeProvider->update(['api_key' => 'sk-ant-test']);
    $settings->update(['assessment_mode' => AssessmentMode::Api]);
    $this->mock(LlmGateway::class)->shouldReceive('structured')->once()
        ->andReturn([
            'status' => 'ok',
            'stop_reason' => 'end_turn',
            'data' => ['skills' => [['name' => 'PHP', 'category' => 'backend', 'level' => 'core']]],
        ]);

    app()->call([new ExtractCv($v->id), 'handle']);

    expect($v->fresh()->keyword_suggestions)->toBeNull();
    Queue::assertPushed(SuggestKeywords::class, fn (SuggestKeywords $job) => $job->cvVersionId === $v->id);
});

it('shows the suggestions on the job profile page', function () {
    KeywordSuggestions::save(cvWithDetails(), keywordAnswer());

    $this->actingAs(User::factory()->create())->get('/job-profile')->assertInertia(fn (Assert $page) => $page
        ->where('profile.active_cv.keyword_suggestions.must_have.0.keyword', 'Livewire')
        ->where('profile.active_cv.keyword_suggestions.must_not.0.keyword', 'Drupal'));
});
