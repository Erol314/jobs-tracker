<?php

declare(strict_types=1);

namespace App\Assessment;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Beta\Messages\BetaOutputConfig\Effort;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Lib\Streaming\MessageAccumulator;
use Anthropic\Messages\Message;
use App\Usage\AiTask;
use App\Usage\AiUsage;
use Closure;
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
    /** Tokens for one answer, thinking included. A call that allows more is streamed: it can take minutes. */
    private const USUAL_TOKENS = 16000;

    /**
     * @param  array<string, mixed>  $schema
     * @param  AiTask  $for  what the call is for, for the usage ledger
     * @param  Closure|null  $eachSecond  called during a long answer; it ends the answer by throwing something
     * @return array{stop_reason: string, data: array<mixed>|null} data: the decoded JSON, which the schema asked for
     *
     * @throws AnthropicException
     * @throws AiPaused
     */
    public function structured(string $apiKey, string $model, string $effort, string $system, string $user,
        array $schema, AiTask $for, int $maxTokens = self::USUAL_TOKENS, ?Closure $eachSecond = null): array
    {
        $answer = $this->send($apiKey, $model, 120.0, [
            'maxTokens' => $maxTokens,
            'system' => [['type' => 'text', 'text' => $system, 'cacheControl' => ['type' => 'ephemeral']]],
            'messages' => [['role' => 'user', 'content' => $user]],
            'outputConfig' => ['effort' => Effort::from($effort), 'format' => ['type' => 'json_schema', 'schema' => $schema]],
        ], $for, $eachSecond);

        $data = $answer['text'] === null ? null : json_decode($answer['text'], true);

        return ['stop_reason' => $answer['stop_reason'], 'data' => is_array($data) ? $data : null];
    }

    /**
     * One turn of a conversation; the last message is the one to answer. With a schema the text is JSON of that shape.
     *
     * @param  list<array{role: 'user'|'assistant', content: string}>  $messages
     * @param  array<string, mixed>|null  $schema
     * @return array{stop_reason: string, text: string|null}
     *
     * @throws AnthropicException
     * @throws AiPaused
     */
    public function chat(string $apiKey, string $model, string $system, array $messages, AiTask $for,
        ?array $schema = null): array
    {
        return $this->send($apiKey, $model, 60.0, [
            // Thinking counts towards this limit too, so it is well above the few sentences asked for.
            'maxTokens' => 4000,
            'system' => $system,
            'messages' => $messages,
            'outputConfig' => ['effort' => Effort::LOW]
                + ($schema === null ? [] : ['format' => ['type' => 'json_schema', 'schema' => $schema]]),
        ], $for);
    }

    /**
     * Every call that spends tokens goes through here, so the owner's pause stops them all and the ledger counts them.
     *
     * @param  array{maxTokens: int}&array<string, mixed>  $params
     * @return array{stop_reason: string, text: string|null}
     *
     * @throws AnthropicException
     * @throws AiPaused
     */
    private function send(string $apiKey, string $model, float $timeout, array $params, AiTask $for,
        ?Closure $eachSecond = null): array
    {
        AiUse::ensureNotPaused();
        $long = $params['maxTokens'] > self::USUAL_TOKENS;
        // For a stream, the time to wait for its start and for each next piece, not for all of it.
        $client = new Client(apiKey: $apiKey, requestOptions: $long
            ? ['timeout' => $timeout, 'streamIdleTimeout' => $timeout]
            // Through the container, so a test can answer in the API's place.
            : ['transporter' => app(GuzzleClient::class, ['config' => ['timeout' => $timeout]])]);

        $params['model'] = $model;
        if (str_starts_with($model, 'claude-opus')) {
            // Server-side fallback to another model when the safety classifier declines.
            $params += ['betas' => ['server-side-fallback-2026-07-01'], 'fallbacks' => 'default'];
        }

        $started = microtime(true);
        $message = $long ? $this->stream($client, $params, $eachSecond) : $client->beta->messages->create(...$params);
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

        return ['stop_reason' => (string) $message->stopReason, 'text' => $text];
    }

    /**
     * @param  array<string, mixed>  $params
     *
     * @throws AnthropicException
     * @throws AiPaused
     */
    private function stream(Client $client, array $params, ?Closure $eachSecond): Message|BetaMessage
    {
        $answer = MessageAccumulator::forBetaMessages();
        $looked = time();
        foreach ($client->beta->messages->createStream(...$params) as $event) {
            $answer->accumulate($event);
            // It can go on for minutes, and leaving the loop hangs up: the rest is neither written nor paid for.
            if ($looked !== time()) {
                $looked = time();
                AiUse::ensureNotPaused();
                $eachSecond && $eachSecond();
            }
        }
        if (! $answer->isComplete()) {
            throw new AnthropicException('The connection to Claude broke off. Try again.');
        }

        return $answer->message();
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
