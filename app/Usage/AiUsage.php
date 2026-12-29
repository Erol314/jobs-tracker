<?php

declare(strict_types=1);

namespace App\Usage;

use App\Models\AiCall;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Writes the usage ledger: one row per call to Claude, or per part when one call did several things.
 *
 * @phpstan-type Tokens array{input: int, output: int, cache_write: int, cache_read: int}
 */
final class AiUsage
{
    public const API = 'api';

    public const CLAUDE_CODE = 'claude_code';

    /** A call sent in a Batch API batch: cheaper, answered within a day. */
    public const BATCH = 'api_batch';

    /**
     * @param  Tokens  $tokens
     * @param  float|null  $cost  what Claude Code reported; null to work it out from the model's price
     */
    public static function record(AiTask $for, string $via, string $model, array $tokens, ?float $cost = null,
        ?int $ms = null, ?string $stopReason = null, ?string $error = null): void
    {
        $cost ??= self::estimate($model, $tokens, batch: $via === self::BATCH);

        // The answer is paid for by now: a ledger that can't be written must not cost the owner the answer too.
        try {
            self::write($for, $via, $model, $tokens, $cost, $ms, $stopReason, $error);
            AiBudget::enforce(); // the meter shows the pause at once, not at the next call
        } catch (Throwable $e) {
            Log::warning('Could not write the AI usage ledger: '.$e->getMessage());
        }
    }

    /** @param  Tokens  $tokens */
    private static function write(AiTask $for, string $via, string $model, array $tokens, ?float $cost, ?int $ms,
        ?string $stopReason, ?string $error): void
    {
        $n = count($for->parts);
        DB::transaction(function () use ($for, $via, $model, $tokens, $cost, $ms, $stopReason, $error, $n) {
            foreach ($for->parts as $i => $part) {
                AiCall::create([
                    'action' => $part['action'],
                    'via' => $via,
                    'model' => $model,
                    'input_tokens' => self::share($tokens['input'], $n, $i),
                    'output_tokens' => self::share($tokens['output'], $n, $i),
                    'cache_write_tokens' => self::share($tokens['cache_write'], $n, $i),
                    'cache_read_tokens' => self::share($tokens['cache_read'], $n, $i),
                    'cost_usd' => $cost === null ? null : $cost / $n,
                    'duration_ms' => $ms,
                    'stop_reason' => $stopReason,
                    'error' => $error,
                    'shared_by' => $n,
                    'job_posting_id' => $part['job']?->id,
                    'source' => $part['job']?->source,
                ]);
            }
        });
    }

    /**
     * USD at the API's prices; null when this model's price is not known here.
     *
     * @param  Tokens  $tokens
     */
    public static function estimate(string $model, array $tokens, bool $batch = false): ?float
    {
        return Prices::of($model, $batch)?->cost($tokens);
    }

    /** Whole tokens for part $i of $n; the first part takes the remainder, so the parts add up to the call. */
    private static function share(int $total, int $n, int $i): int
    {
        return intdiv($total, $n) + ($i === 0 ? $total % $n : 0);
    }
}
