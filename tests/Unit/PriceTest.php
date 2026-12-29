<?php

declare(strict_types=1);

use App\Usage\Price;

/** @return array{input: int, output: int, cache_write: int, cache_read: int} */
function tokens(int $input = 0, int $output = 0, int $cacheWrite = 0, int $cacheRead = 0): array
{
    return ['input' => $input, 'output' => $output, 'cache_write' => $cacheWrite, 'cache_read' => $cacheRead];
}

it('charges each kind of token at its own price', function () {
    $price = new Price(input: 4, output: 20, cacheWrite: 5, cacheRead: 0.2);

    expect($price->cost(tokens(1000, 100, 2000, 10_000)))
        ->toEqualWithDelta((1000 * 4 + 100 * 20 + 2000 * 5 + 10_000 * 0.2) / 1e6, 1e-12);
});

it('charges the long-prompt price for a prompt over its threshold, cached parts included', function () {
    $haiku = new Price(0.1, 0.5, 0.125, 0.01, longPromptFrom: 100_000,
        longPrompt: new Price(0.5, 2.5, 0.625, 0.05));

    expect($haiku->cost(tokens(input: 100_000, output: 1000)))->toEqualWithDelta((10_000 + 500) / 1e6, 1e-12)
        ->and($haiku->cost(tokens(input: 1000, output: 1000, cacheRead: 100_000)))
        ->toEqualWithDelta((500 + 2500 + 5000) / 1e6, 1e-12);
});
