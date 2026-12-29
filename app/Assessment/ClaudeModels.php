<?php

declare(strict_types=1);

namespace App\Assessment;

use Anthropic\Core\Exceptions\AnthropicException;
use App\Usage\Price;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The models the settings page offers. With an API key it is Anthropic's live list (cached for a day), so new
 * models appear and retired ones go by themselves; without one, or when the API cannot be reached, the built-in list.
 *
 * @phpstan-import-type Model from ClaudeGateway
 */
class ClaudeModels
{
    /** Offered when the API cannot be asked. Keep to the newest model of each line. */
    public const BUILT_IN = [
        ['id' => 'claude-haiku-5-5', 'name' => 'Claude Haiku 5.5', 'line' => 'haiku'],
        ['id' => 'claude-sonnet-5-5', 'name' => 'Claude Sonnet 5.5', 'line' => 'sonnet'],
        ['id' => 'claude-opus-5-5', 'name' => 'Claude Opus 5.5', 'line' => 'opus'],
        ['id' => 'claude-fable-5-2', 'name' => 'Claude Fable 5.2', 'line' => 'fable'],
    ];

    /**
     * A model's API price, or null when it is not known here: the API does not give prices.
     * Compared with https://platform.claude.com/docs/en/about-claude/pricing on 2026-12-29.
     * Older models answer with a dated id (claude-haiku-4-5-20251001): the date is ignored.
     */
    public static function price(string $id): ?Price
    {
        return match (preg_replace('/-\d{8}$/', '', $id)) {
            'claude-haiku-5-5' => new Price(0.1, 0.5, cacheRead: 0.01,
                longPrompt: new Price(0.5, 2.5, cacheRead: 0.05)),
            'claude-haiku-4-5' => new Price(1, 5, cacheRead: 0.1),
            'claude-sonnet-5-6', 'claude-sonnet-5-5' => new Price(2, 10, cacheRead: 0.1),
            'claude-sonnet-5' => new Price(2, 10, cacheRead: 0.2),
            'claude-sonnet-4-6' => new Price(3, 15, cacheRead: 0.3),
            'claude-opus-5-6', 'claude-opus-5-5' => new Price(4, 20, cacheRead: 0.2),
            'claude-opus-5', 'claude-opus-4-8', 'claude-opus-4-7' => new Price(5, 25, cacheRead: 0.5),
            'claude-opus-4-6', 'claude-opus-4-5' => new Price(5, 25, cacheRead: 0.5),
            'claude-fable-5-2', 'claude-mythos-5-2' => new Price(8, 40, cacheRead: 0.2),
            'claude-fable-5-1', 'claude-mythos-5-1' => new Price(10, 50, cacheRead: 0.25),
            'claude-fable-5', 'claude-mythos-5' => new Price(10, 50, cacheRead: 1),
            default => null,
        };
    }

    /** Lines from cheapest to dearest; the order of the groups in the list. */
    private const LINE_ORDER = ['haiku', 'sonnet', 'opus', 'fable', 'mythos'];

    private const CACHE_KEY = 'claude-models';

    public function __construct(private ClaudeGateway $gateway) {}

    /**
     * @return array{live: bool, models: list<array{id: string, name: string, line: string|null, deprecated: bool, retires_at: string|null, price: array{0: float|int, 1: float|int}|null}>}
     */
    public function list(?string $apiKey): array
    {
        $live = filled($apiKey) ? $this->fetch($apiKey) : null;
        $models = $live ?? array_map(fn (array $m) => [...$m, 'deprecated' => false, 'retires_at' => null, 'created_at' => ''], self::BUILT_IN);

        // Cheapest line first; within a line the newest first, models headed for retirement last.
        $rank = fn (array $m) => [
            array_search($m['line'], self::LINE_ORDER, true) === false ? 99 : array_search($m['line'], self::LINE_ORDER, true),
            $m['deprecated'],
        ];
        usort($models, function (array $a, array $b) use ($rank): int {
            $byRank = $rank($a) <=> $rank($b);

            return $byRank !== 0 ? $byRank : strcmp($b['created_at'], $a['created_at']);
        });

        return [
            'live' => $live !== null,
            'models' => array_map(fn (array $m) => [
                'id' => $m['id'],
                'name' => $m['name'],
                'line' => $m['line'],
                'deprecated' => $m['deprecated'],
                'retires_at' => $m['retires_at'],
                'price' => self::listPrice($m['id']),
            ], $models),
        ];
    }

    /** @return array{float, float}|null input and output price, for the model picker */
    private static function listPrice(string $id): ?array
    {
        $price = self::price($id);

        return $price === null ? null : [$price->input, $price->output];
    }

    /** A model's name as people say it: from the list when it is known here, else made from the id. Asks nobody. */
    public static function nameOf(string $id): string
    {
        $cached = Cache::get(self::CACHE_KEY);
        foreach ([...(is_array($cached) ? $cached : []), ...self::BUILT_IN] as $model) {
            if (is_array($model) && ($model['id'] ?? null) === $id && is_string($model['name'] ?? null)) {
                return $model['name'];
            }
        }

        return $id;
    }

    /** Ask the API again on the next page load: after the key changed, or when the owner asks. */
    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return list<Model>|null null when the API cannot be reached */
    private function fetch(string $apiKey): ?array
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached)) {
            return $cached === [] ? null : array_values($cached);
        }
        try {
            $models = Cache::remember(self::CACHE_KEY, now()->addDay(), fn () => $this->gateway->models($apiKey));
        } catch (AnthropicException $e) {
            Log::warning('Could not list Claude models: '.$e->getMessage());
            $models = [];
        }
        if ($models === []) {
            Cache::put(self::CACHE_KEY, [], now()->addMinute()); // the page would wait for the same error every time

            return null;
        }

        return $models;
    }
}
