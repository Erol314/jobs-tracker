<?php

declare(strict_types=1);

namespace App\Models;

use App\Usage\Price;
use Illuminate\Database\Eloquent\Model;

/**
 * One model's prices, in USD per million tokens: Anthropic's, read from its price page, and the owner's own, which
 * win.
 */
class ModelPrice extends Model
{
    public const PARTS = ['input', 'output', 'cache_write', 'cache_read'];

    #[\Override]
    protected $guarded = ['id'];

    #[\Override]
    protected function casts(): array
    {
        return [
            'input_usd' => 'float', 'output_usd' => 'float', 'cache_write_usd' => 'float', 'cache_read_usd' => 'float',
            'long_input_usd' => 'float', 'long_output_usd' => 'float', 'long_cache_write_usd' => 'float',
            'long_cache_read_usd' => 'float', 'long_prompt_from' => 'integer',
            'own_input_usd' => 'float', 'own_output_usd' => 'float', 'own_cache_write_usd' => 'float',
            'own_cache_read_usd' => 'float', 'changed_at' => 'datetime',
            'batch_input_usd' => 'float', 'batch_output_usd' => 'float',
        ];
    }

    /** Anthropic's price, with its long-prompt price where it has one. */
    public function anthropicPrice(): ?Price
    {
        return self::price($this->input_usd, $this->output_usd, $this->cache_write_usd, $this->cache_read_usd,
            $this->longPrompt(), $this->long_prompt_from);
    }

    /** The owner's own price; a long prompt still pays Anthropic's long-prompt price. */
    public function ownPrice(): ?Price
    {
        return self::price($this->own_input_usd, $this->own_output_usd, $this->own_cache_write_usd,
            $this->own_cache_read_usd, $this->longPrompt(), $this->long_prompt_from);
    }

    /**
     * The price of a call in a Batch API batch: the price that counts (the owner's, else Anthropic's) with the share
     * off that Anthropic gives batches. Null when Anthropic lists no batch price for the model.
     */
    public function batchPrice(): ?Price
    {
        $price = $this->ownPrice() ?? $this->anthropicPrice();
        if ($price === null || $this->input_usd === null || $this->output_usd === null
            || $this->batch_input_usd === null || $this->batch_output_usd === null) {
            return null;
        }

        return $price->scaled($this->batch_input_usd / $this->input_usd, $this->batch_output_usd / $this->output_usd);
    }

    private function longPrompt(): ?Price
    {
        return self::price($this->long_input_usd, $this->long_output_usd, $this->long_cache_write_usd,
            $this->long_cache_read_usd);
    }

    private static function price(?float $input, ?float $output, ?float $write, ?float $read, ?Price $long = null,
        ?int $longFrom = null): ?Price
    {
        if ($input === null || $output === null || $write === null || $read === null) {
            return null;
        }

        return new Price($input, $output, $write, $read, $long === null ? null : $longFrom, $long);
    }
}
