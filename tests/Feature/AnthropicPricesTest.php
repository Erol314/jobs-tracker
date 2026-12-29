<?php

declare(strict_types=1);

use App\Assessment\ClaudeModels;
use App\Enums\AiAction;
use App\Models\AiCall;
use App\Models\AppSetting;
use App\Models\ModelPrice;
use App\Usage\AiTask;
use App\Usage\AiUsage;
use App\Usage\AnthropicPrices;
use App\Usage\PriceListError;
use App\Usage\Prices;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;

it('reads every model from the saved price page, by the id the API uses', function () {
    $listed = collect(AnthropicPrices::parse(pricePage()))->keyBy('model');

    expect($listed->get('claude-opus-5-5'))->toMatchArray([
        'name' => 'Claude Opus 5.5', 'long_from' => null, 'long' => null,
        'price' => ['input' => 4.0, 'output' => 20.0, 'cache_write' => 5.0, 'cache_read' => 0.2],
    ])
        ->and($listed->get('claude-mythos-5-2')['name'] ?? null)->toBe('Claude Mythos 5.2') // link in the name
        ->and($listed->get('claude-sonnet-5')['price']['input'] ?? null)->toBe(2.0) // footnote mark in the cell
        ->and($listed->get('claude-haiku-5-5'))->toMatchArray([
            'price' => ['input' => 0.1, 'output' => 0.5, 'cache_write' => 0.125, 'cache_read' => 0.01],
            'long_from' => 100_000,
            'long' => ['input' => 0.5, 'output' => 2.5, 'cache_write' => 0.625, 'cache_read' => 0.05],
        ]);
    foreach (ClaudeModels::BUILT_IN as $model) {
        expect($listed->has($model['id']))->toBeTrue();
    }
});

it('refuses a page whose table changed shape or whose prices look wrong', function () {
    expect(fn () => AnthropicPrices::parse(str_replace('Output tokens', 'Output', pricePage())))
        ->toThrow(PriceListError::class, 'no "Output tokens" column')
        ->and(fn () => AnthropicPrices::parse(
            str_replace('<sup>2</sup> | $20 / MTok |', '<sup>2</sup> | $2 / MTok |', pricePage()),
        ))
        ->toThrow(PriceListError::class, 'look wrong')
        ->and(fn () => AnthropicPrices::parse('# Pricing'))->toThrow(PriceListError::class, 'not on the page');
});

it('stores the page\'s prices, notes which changed, and prices calls that had none', function () {
    $call = AiCall::create(['action' => AiAction::Check, 'via' => AiUsage::API, 'model' => 'claude-opus-5-5',
        'input_tokens' => 1_000_000, 'output_tokens' => 0]);
    Http::fake([AnthropicPrices::PAGE.'.md' => Http::sequence()->push(pricePage())->push(
        str_replace('| Claude Opus 5.5 | $4 / MTok', '| Claude Opus 5.5 | $3 / MTok', pricePage()),
    )]);

    expect(AnthropicPrices::sync())->toBe([])
        ->and($call->fresh()?->cost_usd)->toEqualWithDelta(4.0, 1e-9)
        ->and(AppSetting::current()->prices_checked_at)->not->toBeNull();

    expect(AnthropicPrices::sync())->toBe(['claude-opus-5-5'])
        ->and(Prices::of('claude-opus-5-5')?->input)->toBe(3.0)
        ->and(ModelPrice::where('model', 'claude-opus-5-5')->value('changed_at'))->not->toBeNull()
        ->and($call->fresh()?->cost_usd)->toEqualWithDelta(4.0, 1e-9); // what it cost then
});

it('keeps the prices it has when the page can\'t be read, and says why', function () {
    anthropicPrices();
    $checked = AppSetting::current()->prices_checked_at;
    Http::fake([AnthropicPrices::PAGE.'.md' => Http::response('<html>Moved</html>')]);

    expect(fn () => AnthropicPrices::sync())->toThrow(PriceListError::class);
    expect(Prices::of('claude-opus-5-5')?->input)->toBe(4.0)
        ->and(AppSetting::current()->prices_error)->toContain('not on the page')
        ->and(AppSetting::current()->prices_checked_at?->eq($checked))->toBeTrue();
});

it('refuses a page on which most known models are gone', function () {
    anthropicPrices();
    $lines = explode("\n", pricePage());
    $short = implode("\n", array_filter($lines, fn ($l, $i) => $i < 20 || ! str_starts_with($l, '| Claude'),
        ARRAY_FILTER_USE_BOTH));

    expect(fn () => AnthropicPrices::read($short))->toThrow(PriceListError::class, 'lists only');
});

it('reads the page once a day, asked every hour', function () {
    Http::fake([AnthropicPrices::PAGE.'.md' => Http::response(pricePage())]);

    $this->artisan('ai:prices')->assertSuccessful();
    $this->artisan('ai:prices')->expectsOutputToContain('less than')->assertSuccessful();
    Http::assertSentCount(1);

    $this->travel(AnthropicPrices::EVERY_HOURS + 1)->hours();
    $this->artisan('ai:prices')->assertSuccessful();
    Http::assertSentCount(2);

    $events = collect(app(Schedule::class)->events());
    expect($events->contains(fn ($e) => str_contains($e->command ?? '', 'ai:prices')
        && $e->expression === '0 * * * *'))->toBeTrue();
});

it('reads the Batch API prices, and prices a batch call with the same share off its cache tokens', function () {
    $listed = collect(AnthropicPrices::parse(pricePage()))->keyBy('model');
    expect($listed->get('claude-opus-5-5')['batch'] ?? null)->toBe(['input' => 2.0, 'output' => 10.0])
        ->and($listed->get('claude-haiku-5-5')['batch'] ?? null)->toBe(['input' => 0.05, 'output' => 0.25]);

    anthropicPrices();
    $tokens = ['input' => 1_000_000, 'output' => 1_000_000, 'cache_write' => 1_000_000, 'cache_read' => 1_000_000];

    expect(Prices::of('claude-opus-5-5', batch: true)?->cost($tokens))->toEqualWithDelta((4 + 20 + 5 + 0.2) / 2, 1e-9)
        ->and(Prices::of('claude-haiku-5-5', batch: true)?->cost($tokens)) // a long prompt: half the long price
        ->toEqualWithDelta((0.5 + 2.5 + 0.625 + 0.05) / 2, 1e-9);
});

it('records a batch call at the batch price, and the owner\'s own price gets the same share off', function () {
    anthropicPrices();
    $tokens = ['input' => 1_000_000, 'output' => 0, 'cache_write' => 0, 'cache_read' => 0];
    AiUsage::record(AiTask::of(AiAction::Check), AiUsage::BATCH, 'claude-opus-5-5', $tokens);
    ModelPrice::where('model', 'claude-opus-5-5')->update(['own_input_usd' => 3, 'own_output_usd' => 15,
        'own_cache_write_usd' => 3.75, 'own_cache_read_usd' => 0.15]);

    expect(AiCall::sole()->cost_usd)->toEqualWithDelta(2.0, 1e-9)
        ->and(AiUsage::estimate('claude-opus-5-5', $tokens, batch: true))->toEqualWithDelta(1.5, 1e-9);
});
