<?php

namespace App\Assessment;

use Anthropic\Beta\Messages\BetaOutputConfig\Effort;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use GuzzleHttp\Client as GuzzleClient;

/**
 * The one place that talks to the Claude API. Swapped for a fake in tests.
 *
 * @phpstan-type Model array{
 *     id: string,
 *     name: string,
 *     line: string|null,
 *     deprecated: bool,
 *     retires_at: string|null,
 *     created_at: string,
 * }
 */
class ClaudeGateway
{
    /**
     * @param  array<string, mixed>  $schema
     * @return array{stop_reason: string, data: array<mixed>|null} data: the decoded JSON, which the schema asked for
     *
     * @throws AnthropicException
     */
    public function structured(string $apiKey, string $model, string $effort, string $system, string $user, array $schema): array
    {
        $client = new Client(apiKey: $apiKey, requestOptions: ['transporter' => new GuzzleClient(['timeout' => 120.0])]);

        $params = [
            'model' => $model,
            'maxTokens' => 16000,
            'system' => [['type' => 'text', 'text' => $system, 'cacheControl' => ['type' => 'ephemeral']]],
            'messages' => [['role' => 'user', 'content' => $user]],
            'outputConfig' => ['effort' => Effort::from($effort), 'format' => ['type' => 'json_schema', 'schema' => $schema]],
        ];
        if (str_starts_with($model, 'claude-opus')) {
            // Server-side fallback to another model when the safety classifier declines.
            $params += ['betas' => ['server-side-fallback-2026-07-01'], 'fallbacks' => 'default'];
        }

        $message = $client->beta->messages->create(...$params);

        $text = null;
        foreach ($message->content as $block) {
            if ($block instanceof BetaTextBlock) {
                $text = $block->text;
                break;
            }
        }

        $data = $text === null ? null : json_decode($text, true);

        return ['stop_reason' => (string) $message->stopReason, 'data' => is_array($data) ? $data : null];
    }

    /**
     * The models this key can use: active and deprecated ones, not retired ones.
     *
     * @return list<Model>
     *
     * @throws AnthropicException
     */
    public function models(string $apiKey): array
    {
        $client = new Client(apiKey: $apiKey, requestOptions: ['transporter' => new GuzzleClient(['timeout' => 8.0])]);

        $models = [];
        foreach ($client->models->list(limit: 1000)->pagingEachItem() as $m) {
            $models[] = [
                'id' => $m->id,
                'name' => $m->displayName,
                'line' => $m->line,
                'deprecated' => $m->lifecycle !== 'active',
                'retires_at' => $m->retiresAt?->format('Y-m-d'),
                'created_at' => $m->createdAt->format(DATE_ATOM),
            ];
        }

        return $models;
    }
}
