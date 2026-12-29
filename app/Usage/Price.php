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
    /**
     * @param  float  $cacheWrite  writing to the five-minute prompt cache, the app's only cache
     * @param  int|null  $longPromptFrom  a prompt longer than this (cached parts included) pays $longPrompt
     */
    public function __construct(
        public float $input,
        public float $output,
        public float $cacheWrite,
        public float $cacheRead,
        public ?int $longPromptFrom = null,
        public ?self $longPrompt = null,
    ) {}

    /** @param  Tokens  $tokens */
    public function cost(array $tokens): float
    {
        $prompt = $tokens['input'] + $tokens['cache_write'] + $tokens['cache_read'];
        if ($this->longPrompt !== null && $this->longPromptFrom !== null && $prompt > $this->longPromptFrom) {
            return $this->longPrompt->cost($tokens);
        }

        return ($tokens['input'] * $this->input + $tokens['cache_write'] * $this->cacheWrite
            + $tokens['cache_read'] * $this->cacheRead + $tokens['output'] * $this->output) / 1_000_000;
    }
}
