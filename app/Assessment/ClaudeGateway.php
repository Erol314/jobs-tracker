<?php

declare(strict_types=1);

namespace App\Assessment;

use Anthropic\Beta\Messages\BetaOutputConfig\Effort;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use App\Usage\AiTask;
use App\Usage\AiUsage;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;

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
     * @param  AiTask  $for  what the call is for, for the usage ledger
     * @return array{stop_reason: string, data: array<mixed>|null} data: the decoded JSON, which the schema asked for
     *
     * @throws AnthropicException
     * @throws AiPaused
     */
    public function structured(string $apiKey, string $model, string $effort, string $system, string $user,
        array $schema, AiTask $for): array
    {
        AiUse::ensureNotPaused(); // every API call passes here, so the owner's pause stops them all
        // Through the container, so a test can answer in the API's place.
        $http = app(GuzzleClient::class, ['config' => ['timeout' => 120.0]]);
        $client = new Client(apiKey: $apiKey, requestOptions: ['transporter' => $http]);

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

        $started = microtime(true);
        $message = $client->beta->messages->create(...$params);
        // The model that answered: Opus may hand a declined request to another one.
        AiUsage::record($for, AiUsage::API, $message->model, [
            'input' => $message->usage->inputTokens,
            'output' => $message->usage->outputTokens,
            'cache_write' => $message->usage->cacheCreationInputTokens ?? 0,
            'cache_read' => $message->usage->cacheReadInputTokens ?? 0,
        ], ms: (int) round((microtime(true) - $started) * 1000), stopReason: $message->stopReason);
        if ($message->stopReason !== 'end_turn') {
            // The owner only sees "no answer"; this says why: a token limit, a refusal, a pause.
            Log::warning('Claude stopped before the end of its answer.', [
                'model' => $model, 'stop_reason' => $message->stopReason,
                'tokens' => $message->usage->outputTokens, 'most' => $params['maxTokens'],
            ]);
        }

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
