<?php

declare(strict_types=1);

namespace App\Ai\Providers;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Beta\Messages\BetaOutputConfig\Effort;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use App\Ai\AnswerStatus;
use App\Ai\LlmAnswer;
use App\Ai\LlmException;
use App\Ai\LlmGateway;
use App\Assessment\ClaudeError;
use App\Usage\AiTask;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;

/**
 * The one place that talks to the Claude API. Swapped for a fake in tests. The pause and the usage ledger are not
 * its business: MeteredGateway does both around it.
 *
 * @phpstan-type Params array{
 *     model: string,
 *     maxTokens: int,
 *     system: list<array{type: 'text', text: string, cacheControl: array{type: 'ephemeral'}}>,
 *     messages: list<array{role: 'user', content: string}>,
 *     outputConfig: array{effort: Effort, format: array{type: 'json_schema', schema: array<string, mixed>}},
 *     fallbacks?: 'default',
 * }
 */
class AnthropicGateway implements LlmGateway
{
    /** The longest answer a call may give; a verdict needs a few thousand. */
    private const MAX_TOKENS = 16000;

    public function __construct(private readonly string $apiKey) {}

    #[\Override]
    public function structured(string $model, string $effort, string $system, string $user, array $schema,
        AiTask $for): LlmAnswer
    {
        $request = self::request($model, $effort, $system, $user, $schema);
        try {
            $message = $this->client()->beta->messages->create(...$request['params'], betas: $request['betas']);
        } catch (AnthropicException $e) {
            throw self::failed($e);
        }

        return self::answer($message);
    }

    /** Through the container, so a test can answer in the API's place. Batch mode uses it directly. */
    public function client(): Client
    {
        $http = app(GuzzleClient::class, ['config' => ['timeout' => 120.0]]);

        return new Client(apiKey: $this->apiKey, requestOptions: ['transporter' => $http]);
    }

    /** The SDK's error, with the plain words of ClaudeError for the owner. */
    public static function failed(AnthropicException $e): LlmException
    {
        return new LlmException(ClaudeError::explain($e), previous: $e);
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

    /** Reads the JSON the schema asked for, and the tokens and model for the ledger, from a call or a batch. */
    public static function answer(BetaMessage $message): LlmAnswer
    {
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
        $data = is_array($data) ? $data : null;
        $stopReason = (string) $message->stopReason;

        return new LlmAnswer(
            status: match (true) {
                $stopReason === 'refusal' => AnswerStatus::Refused,
                $data === null => AnswerStatus::Empty,
                default => AnswerStatus::Ok,
            },
            data: $data,
            stopReason: $stopReason,
            // The model that answered: Opus may hand a declined request to another one.
            model: $message->model,
            tokens: [
                'input' => $message->usage->inputTokens,
                'output' => $message->usage->outputTokens,
                'cache_write' => $message->usage->cacheCreationInputTokens ?? 0,
                'cache_read' => $message->usage->cacheReadInputTokens ?? 0,
            ],
        );
    }

    #[\Override]
    public function models(): array
    {
        $client = new Client(apiKey: $this->apiKey,
            requestOptions: ['transporter' => new GuzzleClient(['timeout' => 8.0])]);

        $models = [];
        try {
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
        } catch (AnthropicException $e) {
            throw self::failed($e);
        }

        return $models;
    }
}
