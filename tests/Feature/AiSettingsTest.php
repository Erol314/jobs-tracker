<?php

use App\Ai\GatewayFactory;
use App\Ai\LlmException;
use App\Ai\LlmGateway;
use App\Ai\ProviderModels;
use App\Enums\AiProviderType;
use App\Models\AiProvider;
use App\Models\AppSetting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function aiSettingsPayload(array $overrides = []): array
{
    return array_merge([
        'active_provider_id' => AppSetting::current()->active_provider_id,
        'default_model' => 'claude-haiku-5-5',
        'recheck_model' => 'claude-opus-5-5',
        'max_assessments_per_day' => 150,
        'assessment_mode' => 'agent_cli',
    ], $overrides);
}

function fakeProviderFactory(LlmGateway $gateway): void
{
    $factory = Mockery::mock(GatewayFactory::class);
    $factory->shouldReceive('for')->andReturn($gateway);
    app()->instance(GatewayFactory::class, $factory);
}

function liveAiModel(string $id, ?string $line, array $overrides = []): array
{
    return array_merge([
        'id' => $id,
        'name' => $id,
        'line' => $line,
        'deprecated' => false,
        'retires_at' => null,
        'price' => null,
        'created_at' => '2026-01-01T00:00:00+00:00',
    ], $overrides);
}

it('redirects guests', function () {
    $this->get('/settings/ai')->assertRedirect('/login');
    $this->put('/settings/ai', aiSettingsPayload())->assertRedirect('/login');
});

it('redirects legacy /settings/claude to /settings/ai', function () {
    $this->actingAs(User::factory()->create())->get('/settings/claude')->assertRedirect('/settings/ai');
});

it('saves the general AI settings', function () {
    $this->actingAs(User::factory()->create())->put('/settings/ai', aiSettingsPayload())
        ->assertRedirect('/settings/ai')->assertSessionHasNoErrors();

    $s = AppSetting::current();
    expect($s->max_assessments_per_day)->toBe(150);
});

it('adds OpenAI-compatible providers including Gemini and local Ollama without a key', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/settings/ai/providers', [
        'name' => 'Gemini',
        'type' => 'openai_compatible',
        'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
        'api_key' => 'AIza-secret',
        'default_model' => 'gemini-2.5-flash',
        'recheck_model' => 'gemini-2.5-pro',
        'set_active' => true,
    ])->assertRedirect('/settings/ai')->assertSessionHasNoErrors();

    $gemini = AiProvider::where('name', 'Gemini')->sole();
    expect($gemini->type)->toBe(AiProviderType::OpenAiCompatible)
        ->and($gemini->api_key)->toBe('AIza-secret')
        ->and($gemini->isConfigured())->toBeTrue()
        ->and(AppSetting::current()->active_provider_id)->toBe($gemini->id);

    $this->actingAs($user)->post('/settings/ai/providers', [
        'name' => 'Ollama (local)',
        'type' => 'openai_compatible',
        'base_url' => 'http://localhost:11434/v1',
        'api_key' => '',
        'default_model' => 'llama3.2',
        'set_active' => false,
    ])->assertRedirect('/settings/ai')->assertSessionHasNoErrors();

    $ollama = AiProvider::where('name', 'Ollama (local)')->sole();
    expect($ollama->api_key)->toBeNull()
        ->and($ollama->isLocalBaseUrl())->toBeTrue()
        ->and($ollama->isConfigured())->toBeTrue();
});

it('keeps the existing key when the field is left empty', function () {
    $provider = AppSetting::current()->activeProvider;
    $provider->update(['api_key' => 'sk-ant-old']);

    $this->actingAs(User::factory()->create())->put("/settings/ai/providers/{$provider->id}", [
        'name' => 'Anthropic',
        'type' => 'anthropic',
        'api_key' => '',
        'default_model' => 'claude-haiku-5-5',
        'recheck_model' => 'claude-opus-5-5',
    ])->assertRedirect('/settings/ai');

    expect($provider->fresh()->api_key)->toBe('sk-ant-old');
});

it('never sends the api key to the page', function () {
    AppSetting::current()->activeProvider->update(['api_key' => 'sk-ant-secret']);
    $gateway = Mockery::mock(LlmGateway::class);
    $gateway->shouldReceive('models')->andReturn([]);
    fakeProviderFactory($gateway);

    $response = $this->actingAs(User::factory()->create())->get('/settings/ai');

    $response->assertInertia(fn (Assert $page) => $page->component('settings/Ai')
        ->where('providers.0.has_api_key', true)
        ->missing('providers.0.api_key'));
    expect($response->getContent())->not->toContain('sk-ant-secret');
});

it('validates the daily limit', function (mixed $value) {
    $this->actingAs(User::factory()->create())
        ->put('/settings/ai', aiSettingsPayload(['max_assessments_per_day' => $value]))
        ->assertSessionHasErrors('max_assessments_per_day');
})->with([0, 5001, 'many']);

it('offers the built-in Anthropic models without an API key', function () {
    $gateway = Mockery::mock(LlmGateway::class);
    $gateway->shouldNotReceive('models');
    fakeProviderFactory($gateway);

    $this->actingAs(User::factory()->create())->get('/settings/ai')
        ->assertInertia(fn (Assert $page) => $page
            ->where('models.live', false)
            ->where('models.models.0.id', 'claude-haiku-5-5')
            ->where('models.models.0.price', [0.1, 0.5])
            ->has('models.models', count(ProviderModels::ANTHROPIC_BUILT_IN)));
});

it('offers the live list, cheapest line first and newest first, asking the API once a day', function () {
    AppSetting::current()->activeProvider->update(['api_key' => 'sk-ant-abc']);
    $gateway = Mockery::mock(LlmGateway::class);
    $gateway->shouldReceive('models')->once()->andReturn([
        liveAiModel('claude-opus-5-5', 'opus', ['price' => [4, 20]]),
        liveAiModel('claude-haiku-4-5', 'haiku', [
            'deprecated' => true,
            'retires_at' => '2027-02-01',
            'created_at' => '2025-10-01T00:00:00+00:00',
            'price' => [1, 5],
        ]),
        liveAiModel('claude-haiku-6', 'haiku', ['created_at' => '2027-01-01T00:00:00+00:00']),
        liveAiModel('claude-haiku-5-5', 'haiku', ['price' => [0.1, 0.5]]),
        liveAiModel('claude-thing', null),
    ]);
    fakeProviderFactory($gateway);
    $user = User::factory()->create();

    foreach ([1, 2] as $_) {
        $this->actingAs($user)->get('/settings/ai')
            ->assertInertia(fn (Assert $page) => $page
                ->where('models.live', true)
                ->where('models.models', fn ($models) => collect($models)->pluck('id')->all() === [
                    'claude-haiku-6', 'claude-haiku-5-5', 'claude-haiku-4-5', 'claude-opus-5-5', 'claude-thing',
                ])
                ->where('models.models.0.price', null)
                ->where('models.models.2.retires_at', '2027-02-01'));
    }
});

it('falls back to the built-in list when the API cannot be reached, and tries again next time', function () {
    AppSetting::current()->activeProvider->update(['api_key' => 'sk-ant-abc']);
    $gateway = Mockery::mock(LlmGateway::class);
    $gateway->shouldReceive('models')->twice()->andThrow(new LlmException('offline'));
    fakeProviderFactory($gateway);
    $user = User::factory()->create();

    foreach ([1, 2] as $_) {
        $this->actingAs($user)->get('/settings/ai')
            ->assertInertia(fn (Assert $page) => $page->where('models.live', false));
    }
});

it('asks the API again after the key changes or on request', function () {
    $provider = AppSetting::current()->activeProvider;
    $provider->update(['api_key' => 'sk-ant-abc']);
    $gateway = Mockery::mock(LlmGateway::class);
    $gateway->shouldReceive('models')->times(3)->andReturn([liveAiModel('claude-haiku-5-5', 'haiku')]);
    fakeProviderFactory($gateway);
    $user = User::factory()->create();

    $this->actingAs($user)->get('/settings/ai');
    $this->actingAs($user)->put("/settings/ai/providers/{$provider->id}", [
        'name' => 'Anthropic',
        'type' => 'anthropic',
        'api_key' => 'sk-ant-new',
        'default_model' => 'claude-haiku-5-5',
        'recheck_model' => 'claude-opus-5-5',
    ]);
    $this->actingAs($user)->get('/settings/ai');
    $this->actingAs($user)->post('/settings/ai/refresh-models')->assertRedirect();
    $this->actingAs($user)->get('/settings/ai');
});

it('prevents removing the last provider and reassigns active when removing the active one', function () {
    $user = User::factory()->create();
    $first = AppSetting::current()->activeProvider;

    $this->actingAs($user)->delete("/settings/ai/providers/{$first->id}")
        ->assertInertiaFlash('toast.type', 'error');
    expect(AiProvider::count())->toBe(1);

    $second = AiProvider::create([
        'name' => 'OpenAI',
        'type' => AiProviderType::OpenAiCompatible,
        'base_url' => 'https://api.openai.com/v1',
        'api_key' => 'sk-openai',
        'default_model' => 'gpt-4.1-mini',
    ]);
    AppSetting::current()->update(['active_provider_id' => $second->id]);

    $this->actingAs($user)->delete("/settings/ai/providers/{$second->id}")
        ->assertInertiaFlash('toast.type', 'success');
    expect(AppSetting::current()->active_provider_id)->toBe($first->id)
        ->and(AiProvider::count())->toBe(1);
});

it('adds an Antigravity CLI provider and saves agy_cli_path', function () {
    $user = User::factory()->create();
    $agy = tempnam(sys_get_temp_dir(), 'agy-settings');
    chmod($agy, 0755);

    $this->actingAs($user)->post('/settings/ai/providers', [
        'name' => 'Antigravity (agy)',
        'type' => 'antigravity_cli',
        'default_model' => 'gemini-helium-low',
        'recheck_model' => 'gemini-4-neon-medium',
        'set_active' => true,
    ])->assertRedirect('/settings/ai')->assertSessionHasNoErrors();

    $provider = AiProvider::where('type', AiProviderType::AntigravityCli)->sole();
    expect($provider->api_key)->toBeNull()
        ->and($provider->base_url)->toBeNull()
        ->and($provider->default_model)->toBe('gemini-helium-low')
        ->and(AppSetting::current()->active_provider_id)->toBe($provider->id);

    $this->actingAs($user)->put('/settings/ai', aiSettingsPayload([
        'agy_cli_path' => $agy,
    ]))->assertRedirect('/settings/ai')->assertSessionHasNoErrors();

    expect(AppSetting::current()->agentCliPath('antigravity'))->toBe($agy)
        ->and($provider->fresh()->isConfigured())->toBeTrue();
});
