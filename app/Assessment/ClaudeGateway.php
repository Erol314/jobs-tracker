<?php

declare(strict_types=1);

namespace App\Assessment;

use Anthropic\Beta\Messages\BetaMessage;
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
 * @phpstan-type Params array{
 *     model: string,
 *     maxTokens: int,
 *     system: list<array{type: 'text', text: string, cacheControl: array{type: 'ephemeral'}}>,
 *     messages: list<array{role: 'user', content: string}>,
 *     outputConfig: array{effort: Effort, format: array{type: 'json_schema', schema: array<string, mixed>}},
 *     fallbacks?: 'default',
 * }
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
    /** The longest answer a call may give; a verdict needs a few thousand. */
    private const MAX_TOKENS = 16000;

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
        $request = self::request($model, $effort, $system, $user, $schema);

        $started = microtime(true);
        $message = $this->client($apiKey)->beta->messages->create(...$request['params'], betas: $request['betas']);

        return self::answer($message, $for, AiUsage::API, (int) round((microtime(true) - $started) * 1000));
    }

    /** Through the container, so a test can answer in the API's place. */
    public function client(string $apiKey): Client
    {
        $http = app(GuzzleClient::class, ['config' => ['timeout' => 120.0]]);

        return new Client(apiKey: $apiKey, requestOptions: ['transporter' => $http]);
    }

    /**
     * What one call asks for, for a call now or a request in a batch.
     *
     * @param  array<string, mixed>  $schema
     * @return array{params: Params, betas: list<string>}
     */
    public static function request(string $model, string $effort, string $system, string $user, array $schema): array
    {
        $params = [
            'model' => $model,
            'maxTokens' => self::MAX_TOKENS,
            'system' => [['type' => 'text', 'text' => $system, 'cacheControl' => ['type' => 'ephemeral']]],
            'messages' => [['role' => 'user', 'content' => $user]],
            'outputConfig' => ['effort' => Effort::from($effort), 'format' => ['type' => 'json_schema', 'schema' => $schema]],
        ];
        $betas = [];
        if (str_starts_with($model, 'claude-opus')) {
            // Server-side fallback to another model when the safety classifier declines.
            $betas[] = 'server-side-fallback-2026-07-01';
            $params['fallbacks'] = 'default';
        }

        return ['params' => $params, 'betas' => $betas];
    }

    /**
     * Writes the answer to the usage ledger and reads the JSON the schema asked for.
     *
     * @return array{stop_reason: string, data: array<mixed>|null}
     */
    public static function answer(BetaMessage $message, AiTask $for, string $via, ?int $ms = null): array
    {
        // The model that answered: Opus may hand a declined request to another one.
        AiUsage::record($for, $via, $message->model, [
            'input' => $message->usage->inputTokens,
            'output' => $message->usage->outputTokens,
            'cache_write' => $message->usage->cacheCreationInputTokens ?? 0,
            'cache_read' => $message->usage->cacheReadInputTokens ?? 0,
        ], ms: $ms, stopReason: $message->stopReason);
        if ($message->stopReason !== 'end_turn') {
            // The owner only sees "no answer"; this says why: a token limit, a refusal, a pause.
            Log::warning('Claude stopped before the end of its answer.', [
                'model' => $message->model, 'stop_reason' => $message->stopReason,
                'tokens' => $message->usage->outputTokens, 'most' => self::MAX_TOKENS,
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
