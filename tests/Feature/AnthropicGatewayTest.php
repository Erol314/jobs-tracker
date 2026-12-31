<?php

declare(strict_types=1);

use App\Ai\AnswerStatus;
use App\Ai\LlmAnswer;
use App\Ai\LlmException;
use App\Ai\MeteredGateway;
use App\Ai\Providers\AnthropicGateway;
use App\Enums\AiAction;
use App\Models\AiCall;
use App\Usage\AiTask;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Log;

/** Answers the next API call with a message that stopped for this reason. */
function apiAnswers(string $stopReason, string $text): void
{
    $body = json_encode([
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-haiku-5-5',
        'content' => [['type' => 'text', 'text' => $text]],
        'stop_reason' => $stopReason, 'stop_sequence' => null,
        'usage' => ['input_tokens' => 900, 'output_tokens' => 16000],
    ], JSON_THROW_ON_ERROR);
    $handler = HandlerStack::create(new MockHandler([
        new Response(200, ['Content-Type' => 'application/json'], $body),
    ]));
    app()->bind(GuzzleClient::class, fn () => new GuzzleClient(['handler' => $handler]));
}

/** Asks the way the app does: through the metering wrapper around the Anthropic adapter. */
function askForJson(): LlmAnswer
{
    $schema = ['type' => 'object', 'properties' => ['fit' => ['type' => 'integer']]];

    return (new MeteredGateway(new AnthropicGateway('sk-ant-x')))
        ->structured('claude-haiku-5-5', 'low', 'system', 'user', $schema, AiTask::of(AiAction::Keywords));
}

it('logs why an answer ended early, with the tokens it used', function () {
    $log = Log::spy();
    apiAnswers('max_tokens', '{"fit": 8');

    $answer = askForJson();
    expect($answer->status)->toBe(AnswerStatus::Empty)
        ->and($answer->stopReason)->toBe('max_tokens')
        ->and($answer->data)->toBeNull();

    $log->shouldHaveReceived('warning')->once()->withArgs(fn (string $line, array $context) => $context === [
        'model' => 'claude-haiku-5-5', 'stop_reason' => 'max_tokens', 'tokens' => 16000, 'most' => 16000,
    ]);
});

it('logs nothing for a whole answer', function () {
    $log = Log::spy();
    apiAnswers('end_turn', '{"fit": 80}');

    $answer = askForJson();
    expect($answer->status)->toBe(AnswerStatus::Ok)
        ->and($answer->data)->toBe(['fit' => 80])
        ->and($answer->model)->toBe('claude-haiku-5-5');

    $log->shouldNotHaveReceived('warning');
});

it('writes each call to the usage ledger, with its tokens and an estimated cost', function () {
    anthropicPrices();
    apiAnswers('end_turn', '{"fit": 80}');

    askForJson();

    $call = AiCall::sole();
    expect($call->action)->toBe(AiAction::Keywords)
        ->and($call->via)->toBe('api')
        ->and($call->input_tokens)->toBe(900)
        ->and($call->output_tokens)->toBe(16000)
        ->and($call->cost_usd)->toEqualWithDelta((900 * 0.1 + 16000 * 0.5) / 1_000_000, 1e-9);
});

it('tells a refusal apart from an answer without JSON', function () {
    apiAnswers('refusal', '');

    expect(askForJson()->status)->toBe(AnswerStatus::Refused);
});

it('turns an API error into an LlmException in plain words, and writes nothing to the ledger', function () {
    $handler = HandlerStack::create(new MockHandler([
        new Response(401, ['Content-Type' => 'application/json'], json_encode([
            'type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key'],
        ], JSON_THROW_ON_ERROR)),
    ]));
    app()->bind(GuzzleClient::class, fn () => new GuzzleClient(['handler' => $handler]));

    expect(fn () => askForJson())->toThrow(LlmException::class, 'Claude does not accept the API key.')
        ->and(AiCall::count())->toBe(0);
});
