<?php

declare(strict_types=1);

use App\Assessment\ClaudeModels;

/** @return array{input: int, output: int, cache_write: int, cache_read: int} */
function tokens(int $input = 0, int $output = 0, int $cacheWrite = 0, int $cacheRead = 0): array
{
    return ['input' => $input, 'output' => $output, 'cache_write' => $cacheWrite, 'cache_read' => $cacheRead];
}

it('knows the price of every model the app offers', function () {
    foreach (ClaudeModels::BUILT_IN as $model) {
        expect(ClaudeModels::price($model['id']))->not->toBeNull();
    }
});

it('charges cache reads at each model\'s own rate, and cache writes at 1.25 × input', function () {
    $million = 1_000_000;

    expect(ClaudeModels::price('claude-opus-5-5')?->cost(tokens(cacheRead: $million)))->toEqualWithDelta(0.2, 1e-9)
        ->and(ClaudeModels::price('claude-fable-5-2')?->cost(tokens(cacheRead: $million)))->toEqualWithDelta(0.2, 1e-9)
        ->and(ClaudeModels::price('claude-haiku-4-5')?->cost(tokens(cacheWrite: $million)))
        ->toEqualWithDelta(1.25, 1e-9);
});

it('charges Haiku 5.5 its higher price for a prompt over 100K tokens', function () {
    $haiku = ClaudeModels::price('claude-haiku-5-5');

    expect($haiku?->cost(tokens(input: 100_000, output: 1000)))->toEqualWithDelta((10_000 + 500) / 1e6, 1e-9)
        ->and($haiku?->cost(tokens(input: 1000, output: 1000, cacheRead: 100_000)))
        ->toEqualWithDelta((500 + 2500 + 5000) / 1e6, 1e-9);
});

it('prices a dated model id like its plain one, and knows no price for an unknown model', function () {
    expect(ClaudeModels::price('claude-haiku-4-5-20251001'))->toEqual(ClaudeModels::price('claude-haiku-4-5'))
        ->and(ClaudeModels::price('claude-unknown-9'))->toBeNull();
});
