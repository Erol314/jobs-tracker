<?php

declare(strict_types=1);

namespace App\Usage;

/**
 * A model's API price, in USD per million tokens.
 *
 * @phpstan-import-type Tokens from AiUsage
 */
final readonly class Price
{
    /** Writing to the prompt cache for five minutes, the app's only cache, costs this share of the input price. */
    private const CACHE_WRITE = 1.25;

    /** A prompt longer than this (cached parts included) pays $longPrompt, for a model that has one. */
    public const LONG_PROMPT = 100_000;

    /** @param  float  $cacheRead  reading from the prompt cache: its share of the input price differs per model */
    public function __construct(
        public float $input,
        public float $output,
        public float $cacheRead,
        public ?self $longPrompt = null,
    ) {}

    /** @param  Tokens  $tokens */
    public function cost(array $tokens): float
    {
        $prompt = $tokens['input'] + $tokens['cache_write'] + $tokens['cache_read'];
        if ($this->longPrompt !== null && $prompt > self::LONG_PROMPT) {
            return $this->longPrompt->cost($tokens);
        }

        return ($tokens['input'] * $this->input + $tokens['cache_write'] * $this->input * self::CACHE_WRITE
            + $tokens['cache_read'] * $this->cacheRead + $tokens['output'] * $this->output) / 1_000_000;
    }
}
