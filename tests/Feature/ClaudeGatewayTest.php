<?php

declare(strict_types=1);

use App\Assessment\ClaudeGateway;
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

function askForJson(): array
{
    return app(ClaudeGateway::class)->structured('sk-ant-x', 'claude-haiku-5-5', 'low', 'system', 'user', [
        'type' => 'object', 'properties' => ['fit' => ['type' => 'integer']],
    ], AiTask::of(AiAction::Keywords));
}

it('logs why an answer ended early, with the tokens it used', function () {
    $log = Log::spy();
    apiAnswers('max_tokens', '{"fit": 8');

    expect(askForJson())->toBe(['stop_reason' => 'max_tokens', 'data' => null]);

    $log->shouldHaveReceived('warning')->once()->withArgs(fn (string $line, array $context) => $context === [
        'model' => 'claude-haiku-5-5', 'stop_reason' => 'max_tokens', 'tokens' => 16000, 'most' => 16000,
    ]);
});

it('logs nothing for a whole answer', function () {
    $log = Log::spy();
    apiAnswers('end_turn', '{"fit": 80}');

    expect(askForJson())->toBe(['stop_reason' => 'end_turn', 'data' => ['fit' => 80]]);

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
