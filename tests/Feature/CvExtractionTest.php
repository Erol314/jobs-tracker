<?php

use App\Ai\LlmGateway;
use App\Cv\CvExtraction;
use App\Jobs\ExtractCv;
use App\Mcp\Prompts\CheckJobs;
use App\Mcp\Servers\JobsTrackerServer;
use App\Mcp\Tools\GetCv;
use App\Mcp\Tools\SaveCvDetails;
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
    expect(CvExtraction::clean([' PHP ', 'php', 'Laravel', '', str_repeat('x', 80), 'Vue']))->toBe(['PHP', 'Laravel', 'Vue']);
});

it('extracts skills through the API in API mode only', function () {
    $this->post('/cv', ['text' => 'Senior PHP developer']);
    Queue::assertNotPushed(ExtractCv::class); // default mode: Claude Code does it

    $settings = AppSetting::current();
    $settings->activeProvider->update(['api_key' => 'sk-ant-test']);
    $settings->update(['assessment_mode' => 'api']);
    $this->post('/cv', ['text' => 'Senior PHP developer, Laravel']);
    Queue::assertPushed(ExtractCv::class, fn ($job) => $job->cvVersionId === CvVersion::max('id'));
});

function cvAnswer(array $overrides = []): array
{
    return array_replace([
        'residence' => ['city' => 'Belgrade', 'country' => 'rs'],
        'timezone' => 'Europe/Belgrade',
        'languages' => [['language' => 'English', 'level' => 'B2'], ['language' => 'Romanian', 'level' => 'native']],
        'seniority' => 'senior',
        'years_experience' => 7,
        'target_roles' => ['Senior PHP Developer'],
        'skills' => [
            ['name' => 'PHP', 'category' => 'backend', 'level' => 'core', 'years' => 7, 'evidence' => '7+ years of PHP'],
            ['name' => 'Laravel', 'category' => 'backend', 'level' => 'core', 'years' => 6, 'evidence' => null],
            ['name' => 'laravel', 'category' => 'backend', 'level' => 'core', 'years' => 6, 'evidence' => null],
            ['name' => 'Vue', 'category' => 'nonsense', 'level' => 'expert', 'years' => 400, 'evidence' => ''],
        ],
        'domains' => [['name' => 'multi-tenant B2B SaaS', 'evidence' => 'document management SaaS']],
        'remote_work' => 'Worked from Serbia for a French company',
        'education' => ['MSc Computer Science'],
    ], $overrides);
}

it('normalizes what Claude read out of a CV', function () {
    $d = CvExtraction::normalize(cvAnswer(['timezone' => 'Mars/Olympus']));

    expect($d['residence'])->toBe(['city' => 'Belgrade', 'country' => 'RS'])
        ->and($d['timezone'])->toBeNull()
        ->and(array_column($d['skills'], 'name'))->toBe(['PHP', 'Laravel', 'Vue'])
        ->and($d['skills'][2])->toBe(['name' => 'Vue', 'category' => 'other', 'level' => 'familiar', 'years' => null, 'evidence' => null])
        ->and($d['domains'][0]['name'])->toBe('multi-tenant B2B SaaS');
    expect(CvExtraction::normalize([]))->toMatchArray(['skills' => [], 'residence' => ['city' => null, 'country' => null]]);
});

it('stores what Claude returns', function () {
    AppSetting::current()->activeProvider->update(['api_key' => 'sk-ant-test']);
    $v = CvVersion::create(['number' => 1, 'label' => 'EN', 'text' => 'PHP, Laravel, Vue']);
    $this->mock(LlmGateway::class)->shouldReceive('structured')->once()
        ->andReturn(['status' => 'ok', 'stop_reason' => 'end_turn', 'data' => cvAnswer()]);

    app()->call([new ExtractCv($v->id), 'handle']);

    expect($v->fresh()->skills)->toBe(['PHP', 'Laravel', 'Vue'])
        ->and($v->fresh()->details['timezone'])->toBe('Europe/Belgrade');
});

it('lets Claude Code read the CV and save what it says', function () {
    $this->post('/cv', ['text' => 'Senior PHP developer, Laravel and Vue']);
    $v = CvVersion::sole();

    JobsTrackerServer::tool(GetCv::class)->assertOk()->assertSee(["\"cv_version_id\": {$v->id}", '"details": null', 'Senior PHP developer', 'save-cv-details']);
    JobsTrackerServer::tool(SaveCvDetails::class, ['cv_version_id' => $v->id, 'cv' => cvAnswer()])
        ->assertOk()->assertSee(['lives in Belgrade, RS', '3 skills']);
    JobsTrackerServer::tool(SaveCvDetails::class, ['cv_version_id' => 999, 'cv' => cvAnswer()])->assertHasErrors();
    JobsTrackerServer::prompt(CheckJobs::class)->assertSee('get-cv');

    expect($v->fresh()->skills)->toBe(['PHP', 'Laravel', 'Vue']);
});

it('lets the owner correct the skills, and empties them for a new extraction', function () {
    $settings = AppSetting::current();
    $settings->activeProvider->update(['api_key' => 'sk-ant-test']);
    $settings->update(['assessment_mode' => 'api']);
    $v = CvExtraction::save(CvVersion::create(['number' => 1, 'label' => 'EN', 'text' => 'CV']), cvAnswer());

    $this->put("/cv/{$v->id}", ['label' => 'EN', 'text' => 'CV', 'skills' => 'Symfony, PHP , php']);
    expect($v->fresh()->skills)->toBe(['Symfony', 'PHP'])
        ->and(array_column($v->fresh()->details['skills'], 'level'))->toBe(['working', 'core']); // PHP keeps its details
    Queue::assertNotPushed(ExtractCv::class);

    $this->put("/cv/{$v->id}", ['label' => 'EN', 'text' => 'CV', 'skills' => '']);
    expect($v->fresh()->skills)->toBeNull()->and($v->fresh()->details)->toBeNull();
    Queue::assertPushed(ExtractCv::class);
});

it('shows the active CV skills on the profile page', function () {
    $this->post('/cv', ['text' => 'CV']);
    CvExtraction::save(CvVersion::sole(), cvAnswer());

    $this->get('/job-profile')->assertInertia(fn (Assert $page) => $page
        ->where('profile.active_cv.skills', ['PHP', 'Laravel', 'Vue'])
        ->where('profile.active_cv.details.residence.country', 'RS')
        ->where('assessmentMode', 'agent_cli'));
});
