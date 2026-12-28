<?php

namespace App\Ai\Providers;

use Anthropic\Beta\Messages\BetaOutputConfig\Effort;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use App\Ai\LlmException;
use App\Ai\LlmGateway;
use App\Ai\ProviderModels;
use GuzzleHttp\Client as GuzzleClient;

/** Talks to the Anthropic Messages API using a configured API key. */
class AnthropicGateway implements LlmGateway
{
    public function __construct(private string $apiKey) {}

    public function structured(string $model, string $effort, string $system, string $user, array $schema): array
    {
        $client = new Client(
            apiKey: $this->apiKey,
            requestOptions: ['transporter' => new GuzzleClient(['timeout' => 120.0])],
        );

        $params = [
            'model' => $model,
            'maxTokens' => 16000,
            'system' => [['type' => 'text', 'text' => $system, 'cacheControl' => ['type' => 'ephemeral']]],
            'messages' => [['role' => 'user', 'content' => $user]],
            'outputConfig' => [
                'effort' => Effort::from($effort),
                'format' => ['type' => 'json_schema', 'schema' => $schema],
            ],
        ];
        if (str_starts_with($model, 'claude-opus')) {
            // Server-side fallback to another model when the safety classifier declines.
            $params += ['betas' => ['server-side-fallback-2026-07-01'], 'fallbacks' => 'default'];
        }

        try {
            $message = $client->beta->messages->create(...$params);
        } catch (AnthropicException $e) {
            throw new LlmException($e->getMessage(), (int) $e->getCode(), $e);
        }

        $stopReason = (string) $message->stopReason;
        if ($stopReason === 'refusal') {
            return ['status' => 'refused', 'data' => null, 'stop_reason' => 'refusal'];
        }

        $text = null;
        foreach ($message->content as $block) {
            if ($block instanceof BetaTextBlock) {
                $text = $block->text;
                break;
            }
        }

        $data = $text === null ? null : json_decode($text, true);
        if (! is_array($data)) {
            return ['status' => 'empty', 'data' => null, 'stop_reason' => $stopReason];
        }

        return ['status' => 'ok', 'data' => $data, 'stop_reason' => $stopReason];
    }

    public function models(): array
    {
        $client = new Client(
            apiKey: $this->apiKey,
            requestOptions: ['transporter' => new GuzzleClient(['timeout' => 8.0])],
        );

        try {
            $models = [];
            foreach ($client->models->list(limit: 1000)->pagingEachItem() as $m) {
                $models[] = [
                    'id' => $m->id,
                    'name' => $m->displayName,
                    'line' => $m->line,
                    'deprecated' => $m->lifecycle !== 'active',
                    'retires_at' => $m->retiresAt?->format('Y-m-d'),
                    'price' => ProviderModels::ANTHROPIC_PRICES[$m->id] ?? null,
                    'created_at' => $m->createdAt->format(DATE_ATOM),
                ];
            }

            return $models;
        } catch (AnthropicException $e) {
            throw new LlmException($e->getMessage(), (int) $e->getCode(), $e);
        }
    }
}
