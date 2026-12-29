<?php

declare(strict_types=1);

namespace App\Assessment;

use Anthropic\Core\Exceptions\AnthropicException;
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

    /** USD per million input / output tokens, for the models whose price is known here. The API does not give prices. */
    public const PRICES = [
        'claude-haiku-5-5' => [0.1, 0.5],
        'claude-haiku-4-5' => [1, 5],
        'claude-sonnet-5-5' => [2, 10],
        'claude-sonnet-5' => [2, 10],
        'claude-sonnet-4-6' => [3, 15],
        'claude-opus-5-5' => [4, 20],
        'claude-opus-5' => [5, 25],
        'claude-opus-4-8' => [5, 25],
        'claude-opus-4-7' => [5, 25],
        'claude-opus-4-6' => [5, 25],
        'claude-fable-5-2' => [8, 40],
        'claude-fable-5-1' => [10, 50],
        'claude-fable-5' => [10, 50],
        'claude-mythos-5-2' => [8, 40],
        'claude-mythos-5-1' => [10, 50],
    ];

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
                'price' => self::PRICES[$m['id']] ?? null,
            ], $models),
        ];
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
        try {
            $models = Cache::remember(self::CACHE_KEY, now()->addDay(), fn () => $this->gateway->models($apiKey));
        } catch (AnthropicException $e) {
            Log::warning('Could not list Claude models: '.$e->getMessage());

            return null; // not cached: the next page load tries again
        }
        if ($models === []) {
            self::forget(); // nor is an empty list

            return null;
        }

        return $models;
    }
}
