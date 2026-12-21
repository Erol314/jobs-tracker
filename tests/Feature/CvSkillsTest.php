<?php

use App\Assessment\ClaudeGateway;
use App\Cv\SkillExtraction;
use App\Jobs\ExtractCvSkills;
use App\Mcp\Prompts\CheckJobs;
use App\Mcp\Servers\JobsTrackerServer;
use App\Mcp\Tools\GetCv;
use App\Mcp\Tools\SaveCvSkills;
use App\Models\AppSetting;
use App\Models\CvVersion;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Queue::fake();
    $this->actingAs(User::factory()->create());
});

it('cleans extracted skills', function () {
    expect(SkillExtraction::clean([' PHP ', 'php', 'Laravel', '', str_repeat('x', 80), 'Vue']))->toBe(['PHP', 'Laravel', 'Vue']);
});

it('extracts skills through the API in API mode only', function () {
    $this->post('/cv', ['text' => 'Senior PHP developer']);
    Queue::assertNotPushed(ExtractCvSkills::class); // default mode: Claude Code does it

    AppSetting::current()->update(['assessment_mode' => 'api', 'claude_api_key' => 'sk-ant-test']);
    $this->post('/cv', ['text' => 'Senior PHP developer, Laravel']);
    Queue::assertPushed(ExtractCvSkills::class, fn ($job) => $job->cvVersionId === CvVersion::max('id'));
});

it('stores what Claude returns', function () {
    AppSetting::current()->update(['claude_api_key' => 'sk-ant-test']);
    $v = CvVersion::create(['number' => 1, 'label' => 'EN', 'text' => 'PHP, Laravel, Vue']);
    $this->mock(ClaudeGateway::class)->shouldReceive('structured')->once()
        ->andReturn(['stop_reason' => 'end_turn', 'data' => ['skills' => ['PHP', 'Laravel', 'laravel', 'Vue']]]);

    app()->call([new ExtractCvSkills($v->id), 'handle']);

    expect($v->fresh()->skills)->toBe(['PHP', 'Laravel', 'Vue']);
});

it('lets Claude Code read the CV and save its skills', function () {
    $this->post('/cv', ['text' => 'Senior PHP developer, Laravel and Vue']);
    $v = CvVersion::sole();

    JobsTrackerServer::tool(GetCv::class)->assertOk()->assertSee(["\"cv_version_id\": {$v->id}", '"skills": null', 'Senior PHP developer']);
    JobsTrackerServer::tool(SaveCvSkills::class, ['cv_version_id' => $v->id, 'skills' => ['PHP', 'Laravel', 'Vue']])
        ->assertOk()->assertSee('Saved 3 skills');
    JobsTrackerServer::tool(SaveCvSkills::class, ['cv_version_id' => 999, 'skills' => ['PHP']])->assertHasErrors();
    JobsTrackerServer::prompt(CheckJobs::class)->assertSee('get-cv');

    expect($v->fresh()->skills)->toBe(['PHP', 'Laravel', 'Vue']);
});

it('lets the owner correct the skills, and empties them for a new extraction', function () {
    AppSetting::current()->update(['assessment_mode' => 'api', 'claude_api_key' => 'sk-ant-test']);
    $v = CvVersion::create(['number' => 1, 'label' => 'EN', 'text' => 'CV', 'skills' => ['PHP']]);

    $this->put("/cv/{$v->id}", ['label' => 'EN', 'text' => 'CV', 'skills' => 'PHP, Symfony , php']);
    expect($v->fresh()->skills)->toBe(['PHP', 'Symfony']);
    Queue::assertNotPushed(ExtractCvSkills::class);

    $this->put("/cv/{$v->id}", ['label' => 'EN', 'text' => 'CV', 'skills' => '']);
    expect($v->fresh()->skills)->toBeNull();
    Queue::assertPushed(ExtractCvSkills::class);
});

it('shows the active CV skills on the profile page', function () {
    $this->post('/cv', ['text' => 'CV']);
    CvVersion::sole()->update(['skills' => ['PHP', 'Laravel']]);

    $this->get('/job-profile')->assertInertia(fn (Assert $page) => $page
        ->where('profile.active_cv.skills', ['PHP', 'Laravel'])->where('assessmentMode', 'claude_code'));
});
