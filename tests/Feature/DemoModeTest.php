<?php

declare(strict_types=1);

use App\Demo\Demo;
use App\Enums\AssessmentMode;
use App\Models\AppSetting;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->owner = User::factory()->create();
});

it('signs every visitor in as the demo user, and tells the pages it is the demo', function () {
    config(['app.demo' => true]);

    $this->get('/board')->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('demo', true)
            ->where('auth.user.id', $this->owner->id));
    $this->assertAuthenticatedAs($this->owner);
});

it('refuses what would reach the internet, a key or the account, and says why', function () {
    config(['app.demo' => true]);
    AppSetting::current()->update(['default_model' => 'claude-haiku-5-5']);

    $this->from('/settings/claude')->put(route('claude-settings.update'), ['default_model' => 'claude-opus-5-5'])
        ->assertRedirect('/settings/claude')
        ->assertInertiaFlash('toast.type', 'error')
        ->assertInertiaFlash('toast.message', 'Not in the demo: it would change a key or mail settings. '
            .'Run your own copy to use it.');
    expect(AppSetting::current()->default_model)->toBe('claude-haiku-5-5');

    $this->from('/board')->post(route('logout'))->assertRedirect('/board');
    $this->assertAuthenticatedAs($this->owner);
});

it('adds a pasted job in the demo, but does not fetch one by its link', function () {
    config(['app.demo' => true]);

    $this->from('/jobs/create')->post(route('jobs.store'), ['url' => 'https://example.com/job'])
        ->assertRedirect('/jobs/create')
        ->assertInertiaFlash('toast.message', 'Not in the demo: it would fetch the page from the internet: paste the '
            .'job description instead. Run your own copy to use it.');
    expect(JobPosting::count())->toBe(0);

    $this->post(route('jobs.store'), ['url' => 'https://example.com/job', 'text' => 'Backend Engineer. PHP.'])
        ->assertRedirect();
    expect(JobPosting::sole()->description)->toContain('PHP');
});

it('changes nothing outside the demo', function () {
    $this->get('/board')->assertRedirect('/login');
    $this->assertGuest();
});

it('names only routes that exist', function () {
    $names = array_merge(...array_values(Demo::REFUSED));

    expect(array_filter($names, fn (string $name): bool => ! Route::has($name)))->toBe([]);
});

it('answers checks on the API path in the demo, with a key and no batches, without saving them', function () {
    AppSetting::current()->update(['assessment_mode' => 'claude_code', 'batch_checks' => true]);
    config(['app.demo' => true]);

    $settings = AppSetting::current();
    $settings->update(['default_model' => 'claude-opus-5-5']);

    expect($settings->assessment_mode)->toBe(AssessmentMode::Api)
        ->and($settings->claude_api_key)->toBe('demo')
        ->and($settings->batch_checks)->toBeFalse()
        ->and(DB::table('app_settings')->value('assessment_mode'))->toBe('claude_code')
        ->and(DB::table('app_settings')->value('default_model'))->toBe('claude-opus-5-5');
});
