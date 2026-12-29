<?php

declare(strict_types=1);

namespace App\Usage;

use App\Assessment\ClaudeModels;
use App\Models\AiCall;
use App\Models\ModelPrice;

/** The price the app counts with: the owner's own from Settings › AI spend, else Anthropic's. */
final class Prices
{
    /** @param  bool  $batch  the call went in a Batch API batch, which costs less */
    public static function of(string $model, bool $batch = false): ?Price
    {
        $row = ModelPrice::where('model', ClaudeModels::baseId($model))->first();

        return $batch ? $row?->batchPrice() : ($row?->ownPrice() ?? $row?->anthropicPrice());
    }

    /**
     * Works out the cost of calls recorded without one, now that their model may have a price. Calls that had a
     * price keep it: that is what they cost then.
     *
     * @return int how many calls got a cost
     */
    public static function fillUnpriced(): int
    {
        $filled = 0;
        AiCall::whereNull('cost_usd')->lazyById()->each(function (AiCall $call) use (&$filled): void {
            $cost = AiUsage::estimate($call->model, ['input' => $call->input_tokens, 'output' => $call->output_tokens,
                'cache_write' => $call->cache_write_tokens, 'cache_read' => $call->cache_read_tokens],
                batch: $call->via === AiUsage::BATCH);
            if ($cost !== null) {
                $call->update(['cost_usd' => $cost]);
                $filled++;
            }
        });

        return $filled;
    }
}
