<?php

namespace App\Ai;

use App\Enums\AiProviderType;
use App\Models\AiProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The models the Settings → AI page offers for a provider. When configured, it fetches the provider's live
 * model list (cached for a day); for Anthropic it falls back to the built-in list when unreachable.
 */
class ProviderModels
{
    /** Offered when Anthropic cannot be asked. Keep to the newest model of each line. */
    public const ANTHROPIC_BUILT_IN = [
        ['id' => 'claude-haiku-5-5', 'name' => 'Claude Haiku 5.5', 'line' => 'haiku'],
        ['id' => 'claude-sonnet-5-5', 'name' => 'Claude Sonnet 5.5', 'line' => 'sonnet'],
        ['id' => 'claude-opus-5-5', 'name' => 'Claude Opus 5.5', 'line' => 'opus'],
        ['id' => 'claude-fable-5-2', 'name' => 'Claude Fable 5.2', 'line' => 'fable'],
    ];

    /** USD per million input / output tokens for Anthropic models. The Anthropic API does not return prices. */
    public const ANTHROPIC_PRICES = [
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

    /** Lines from cheapest to dearest; the order of the groups in the Anthropic list. */
    private const LINE_ORDER = ['haiku', 'sonnet', 'opus', 'fable', 'mythos'];

    public function __construct(private GatewayFactory $factory) {}

    /**
     * @return array{
     *     live: bool,
     *     models: list<array{
     *         id: string,
     *         name: string,
     *         line: string|null,
     *         deprecated: bool,
     *         retires_at: string|null,
     *         price: array{0: float|int, 1: float|int}|null,
     *     }>,
     * }
     */
    public function list(?AiProvider $provider): array
    {
        if ($provider === null) {
            return ['live' => false, 'models' => $this->builtInAnthropic()];
        }

        $live = $provider->isConfigured() ? $this->fetch($provider) : null;
        if ($provider->type !== AiProviderType::Anthropic) {
            $models = $live ?? [];
            usort($models, fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']));

            return ['live' => $live !== null, 'models' => array_map($this->format(...), $models)];
        }

        $models = $live ?? array_map(
            fn (array $m) => [
                ...$m,
                'deprecated' => false,
                'retires_at' => null,
                'price' => self::anthropicPrice($m['id']),
                'created_at' => '',
            ],
            self::ANTHROPIC_BUILT_IN,
        );

        // Cheapest line first; within a line the newest first, models headed for retirement last.
        $rank = fn (array $m) => [
            array_search($m['line'], self::LINE_ORDER, true) === false
                ? 99
                : array_search($m['line'], self::LINE_ORDER, true),
            $m['deprecated'],
        ];
        usort(
            $models,
            fn (array $a, array $b) => $rank($a) <=> $rank($b)
                ?: strcmp($b['created_at'] ?? '', $a['created_at'] ?? ''),
        );

        return ['live' => $live !== null, 'models' => array_map($this->format(...), $models)];
    }

    /** Forget cached models for one provider, or all providers when null. */
    public static function forget(?int $providerId = null): void
    {
        if ($providerId !== null) {
            Cache::forget(self::cacheKey($providerId));

            return;
        }

        foreach (AiProvider::pluck('id') as $id) {
            Cache::forget(self::cacheKey((int) $id));
        }
    }

    private static function cacheKey(int $providerId): string
    {
        return "ai-models:{$providerId}";
    }

    /**
     * @return list<array{
     *     id: string,
     *     name: string,
     *     line: string|null,
     *     deprecated: bool,
     *     retires_at: string|null,
     *     price: array{0: float|int, 1: float|int}|null,
     * }>
     */
    private function builtInAnthropic(): array
    {
        return array_map(fn (array $m) => [
            'id' => $m['id'],
            'name' => $m['name'],
            'line' => $m['line'],
            'deprecated' => false,
            'retires_at' => null,
            'price' => self::anthropicPrice($m['id']),
        ], self::ANTHROPIC_BUILT_IN);
    }

    /**
     * @param  array<string, mixed>  $m
     * @return array{
     *     id: string,
     *     name: string,
     *     line: string|null,
     *     deprecated: bool,
     *     retires_at: string|null,
     *     price: array{0: float|int, 1: float|int}|null,
     * }
     */
    private function format(array $m): array
    {
        return [
            'id' => (string) $m['id'],
            'name' => (string) $m['name'],
            'line' => isset($m['line']) && is_string($m['line']) ? $m['line'] : null,
            'deprecated' => (bool) ($m['deprecated'] ?? false),
            'retires_at' => isset($m['retires_at']) && is_string($m['retires_at']) ? $m['retires_at'] : null,
            'price' => $m['price'] ?? null,
        ];
    }

    /** @return array{0: float|int, 1: float|int}|null */
    private static function anthropicPrice(string $id): ?array
    {
        return self::ANTHROPIC_PRICES[$id] ?? null;
    }

    /** @return list<array<string, mixed>>|null null when the provider cannot be reached */
    private function fetch(AiProvider $provider): ?array
    {
        $key = self::cacheKey($provider->id);
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return array_values($cached);
        }

        try {
            $models = $this->factory->for($provider)->models();
        } catch (LlmException $e) {
            Log::warning("Could not list models for {$provider->name}: ".$e->getMessage());

            return null; // not cached: the next page load tries again
        }
        if ($models === []) {
            return null;
        }
        Cache::put($key, $models, now()->addDay());

        return $models;
    }
}
