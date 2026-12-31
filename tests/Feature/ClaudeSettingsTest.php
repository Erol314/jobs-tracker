<?php

declare(strict_types=1);

use Anthropic\Core\Exceptions\APIConnectionException;
use App\Ai\LlmGateway;
use App\Ai\Providers\AnthropicGateway;
use App\Assessment\ClaudeModels;
use App\Models\AppSetting;
use App\Models\User;
use GuzzleHttp\Psr7\Request;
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
    $this->mock(LlmGateway::class)->shouldReceive('models')->andReturn([]);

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

function liveModel(string $id, ?string $line, array $overrides = []): array
{
    return array_merge(['id' => $id, 'name' => $id, 'line' => $line, 'deprecated' => false, 'retires_at' => null, 'created_at' => '2026-01-01T00:00:00+00:00'], $overrides);
}

it('offers the built-in models without an API key', function () {
    anthropicPrices();
    $this->mock(LlmGateway::class)->shouldNotReceive('models');

    $this->actingAs(User::factory()->create())->get('/settings/claude')
        ->assertInertia(fn (Assert $page) => $page
            ->where('models.live', false)
            ->where('models.models.0.id', 'claude-haiku-5-5')
            ->where('models.models.0.price', [0.1, 0.5])
            ->has('models.models', count(ClaudeModels::BUILT_IN)));
});

it('offers the live list, cheapest line first and newest first, asking the API once a day', function () {
    AppSetting::current()->update(['claude_api_key' => 'sk-ant-abc']);
    $this->mock(LlmGateway::class)->shouldReceive('models')->once()->andReturn([
        liveModel('claude-opus-5-5', 'opus'),
        liveModel('claude-haiku-4-5', 'haiku', ['deprecated' => true, 'retires_at' => '2027-02-01', 'created_at' => '2025-10-01T00:00:00+00:00']),
        liveModel('claude-haiku-6', 'haiku', ['created_at' => '2027-01-01T00:00:00+00:00']),
        liveModel('claude-haiku-5-5', 'haiku'),
        liveModel('claude-thing', null),
    ]);
    $user = User::factory()->create();

    foreach ([1, 2] as $_) {
        $this->actingAs($user)->get('/settings/claude')
            ->assertInertia(fn (Assert $page) => $page
                ->where('models.live', true)
                ->where('models.models', fn ($models) => collect($models)->pluck('id')->all() === [
                    'claude-haiku-6', 'claude-haiku-5-5', 'claude-haiku-4-5', 'claude-opus-5-5', 'claude-thing',
                ])
                ->where('models.models.0.price', null)
                ->where('models.models.2.retires_at', '2027-02-01'));
    }
});

it('falls back to the built-in list when the API cannot be reached, and tries again a minute later', function () {
    AppSetting::current()->update(['claude_api_key' => 'sk-ant-abc']);
    $this->mock(LlmGateway::class)->shouldReceive('models')->times(3)
        ->andThrow(AnthropicGateway::failed(
            new APIConnectionException(new Request('GET', '/v1/models'), new RuntimeException('offline'))));
    $user = User::factory()->create();
    $visit = fn () => $this->actingAs($user)->get('/settings/claude')
        ->assertInertia(fn (Assert $page) => $page->where('models.live', false));

    $visit();
    $visit(); // does not wait for the same error again
    $this->travel(2)->minutes();
    $visit();
    $this->actingAs($user)->post('/settings/claude/refresh-models');
    $visit(); // asked for, so it tries at once
});

it('asks the API again after the key changes or on request', function () {
    AppSetting::current()->update(['claude_api_key' => 'sk-ant-abc']);
    $this->mock(LlmGateway::class)->shouldReceive('models')->times(3)
        ->andReturn([liveModel('claude-haiku-5-5', 'haiku')]);
    $user = User::factory()->create();

    $this->actingAs($user)->get('/settings/claude');
    $this->actingAs($user)->put('/settings/claude', claudeSettings(['claude_api_key' => 'sk-ant-new']));
    $this->actingAs($user)->get('/settings/claude');
    $this->actingAs($user)->post('/settings/claude/refresh-models')->assertRedirect();
    $this->actingAs($user)->get('/settings/claude');
});
