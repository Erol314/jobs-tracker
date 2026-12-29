<?php

declare(strict_types=1);

use App\Enums\AiAction;
use App\Models\AiCall;
use App\Models\ModelPrice;
use App\Models\User;
use App\Usage\AiUsage;
use App\Usage\AnthropicPrices;
use App\Usage\Prices;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    anthropicPrices();
    $this->actingAs(User::factory()->create());
});

/** @param  array<string, string>  $row */
function savePrices(array $row): TestResponse
{
    $row += ['cache_write' => $row['input'] === '' ? '' : (string) (1.25 * (float) $row['input'])];

    return test()->put(route('ai-spend-settings.update-prices'), ['prices' => [$row]]);
}

function ledgerCall(string $model, ?float $cost): AiCall
{
    return AiCall::create(['action' => AiAction::Check, 'via' => AiUsage::API, 'model' => $model,
        'input_tokens' => 1_000_000, 'output_tokens' => 0, 'cost_usd' => $cost]);
}

it('counts with the owner\'s price instead of Anthropic\'s, keeping Anthropic\'s long-prompt price', function () {
    savePrices(['model' => 'claude-haiku-5-5', 'input' => '0.2', 'output' => '1', 'cache_read' => '0.02'])
        ->assertRedirect(route('ai-spend-settings.edit'));
    $tokens = ['input' => 1_000_000, 'output' => 0, 'cache_write' => 0, 'cache_read' => 0];

    expect(AiUsage::estimate('claude-haiku-5-5', ['input' => 50_000] + $tokens))->toEqualWithDelta(0.01, 1e-9)
        ->and(AiUsage::estimate('claude-haiku-5-5', $tokens))->toEqualWithDelta(0.5, 1e-9) // over 100K: built-in
        ->and(Prices::of('claude-haiku-5-5')?->input)->toBe(0.2);
});

it('goes back to Anthropic\'s price when a row is emptied', function () {
    ModelPrice::where('model', 'claude-opus-5-5')->update(['own_input_usd' => 9, 'own_output_usd' => 9,
        'own_cache_write_usd' => 9, 'own_cache_read_usd' => 9]);

    savePrices(['model' => 'claude-opus-5-5', 'input' => '', 'output' => '', 'cache_read' => '']);

    expect(Prices::of('claude-opus-5-5')?->input)->toBe(4.0);
});

it('refuses a row with only some prices', function () {
    savePrices(['model' => 'claude-opus-5-5', 'input' => '4', 'output' => '', 'cache_read' => ''])
        ->assertSessionHasErrors(['prices.0.output', 'prices.0.cache_read']);

    expect(ModelPrice::whereNotNull('own_input_usd')->count())->toBe(0);
});

it('gives calls without a price their cost, and leaves priced ones as they were', function () {
    $unpriced = ledgerCall('claude-newmodel-6-20270101', null);
    $priced = ledgerCall('claude-opus-5-5', 0.123);

    savePrices(['model' => 'claude-newmodel-6', 'input' => '3', 'output' => '15', 'cache_read' => '0.3'])
        ->assertInertiaFlash('toast.message', 'Prices saved. 1 call(s) without a price got their cost.');

    expect($unpriced->fresh()?->cost_usd)->toEqualWithDelta(3.0, 1e-9)
        ->and($priced->fresh()?->cost_usd)->toBe(0.123);
});

it('lists the offered models and the ones the ledger has seen, with both prices', function () {
    ledgerCall('claude-newmodel-6-20270101', null);
    ModelPrice::where('model', 'claude-opus-5-5')->update(['own_input_usd' => 3, 'own_output_usd' => 15,
        'own_cache_write_usd' => 3.75, 'own_cache_read_usd' => 0.1]);

    $this->get(route('ai-spend-settings.edit'))->assertInertia(fn (Assert $page) => $page
        ->component('settings/AiSpend')
        ->where('pricesError', null)
        ->has('pricesCheckedAt')
        ->where('prices', function ($rows) {
            $byModel = collect($rows)->keyBy('model');
            expect($byModel->get('claude-newmodel-6'))
                ->toMatchArray(['anthropic' => null, 'own' => null, 'used' => true])
                ->and($byModel->get('claude-opus-4')['used'] ?? null)->toBeFalse() // retired: shown on request
                ->and($byModel->get('claude-opus-5-5'))->toMatchArray([
                    'anthropic' => ['input' => 4, 'output' => 20, 'cache_write' => 5, 'cache_read' => 0.2],
                    'own' => ['input' => 3, 'output' => 15, 'cache_write' => 3.75, 'cache_read' => 0.1],
                ]);

            return true;
        }));
});

it('names the models without a price on the Usage page', function () {
    ledgerCall('claude-newmodel-6-20270101', null);

    $this->get(route('usage'))->assertInertia(fn (Assert $page) => $page
        ->where('totals.unpriced', 1)
        ->where('unpriced_models', ['claude-newmodel-6'])
        ->whereNot('pricesCheckedAt', null));
});

it('checks the prices now when the owner asks, and says when the page could not be read', function () {
    Http::fake([AnthropicPrices::PAGE.'.md' => Http::sequence()
        ->push(str_replace('| Claude Opus 5.5 | $4 / MTok', '| Claude Opus 5.5 | $3 / MTok', pricePage()))
        ->push('nothing here')]);

    $this->post(route('ai-spend-settings.check-prices'))
        ->assertInertiaFlash('toast.message', 'Prices checked. Changed: claude-opus-5-5.');
    $this->post(route('ai-spend-settings.check-prices'))->assertInertiaFlash('toast.type', 'error');
});
