<?php

use App\Models\AppSetting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function claudeSettings(array $overrides = []): array
{
    return array_merge([
        'claude_api_key' => 'sk-ant-abc',
        'default_model' => 'claude-haiku-5-5',
        'recheck_model' => 'claude-opus-5-5',
        'max_assessments_per_day' => 150,
        'assessment_mode' => 'claude_code',
    ], $overrides);
}

it('redirects guests', function () {
    $this->get('/settings/claude')->assertRedirect('/login');
    $this->put('/settings/claude', claudeSettings())->assertRedirect('/login');
});

it('saves the settings', function () {
    $this->actingAs(User::factory()->create())->put('/settings/claude', claudeSettings())
        ->assertRedirect('/settings/claude')->assertSessionHasNoErrors();

    $s = AppSetting::current();
    expect($s->claude_api_key)->toBe('sk-ant-abc')->and($s->max_assessments_per_day)->toBe(150);
});

it('keeps the existing key when the field is left empty', function () {
    AppSetting::current()->update(['claude_api_key' => 'sk-ant-old']);

    $this->actingAs(User::factory()->create())->put('/settings/claude', claudeSettings(['claude_api_key' => '']));

    expect(AppSetting::current()->claude_api_key)->toBe('sk-ant-old');
});

it('never sends the key to the page', function () {
    AppSetting::current()->update(['claude_api_key' => 'sk-ant-secret']);

    $response = $this->actingAs(User::factory()->create())->get('/settings/claude');

    $response->assertInertia(fn (Assert $page) => $page->component('settings/Claude')
        ->where('settings.has_api_key', true)
        ->missing('settings.claude_api_key'));
    expect($response->getContent())->not->toContain('sk-ant-secret');
});

it('validates the daily limit', function (mixed $value) {
    $this->actingAs(User::factory()->create())
        ->put('/settings/claude', claudeSettings(['max_assessments_per_day' => $value]))
        ->assertSessionHasErrors('max_assessments_per_day');
})->with([0, 5001, 'many']);
