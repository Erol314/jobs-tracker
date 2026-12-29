<?php

declare(strict_types=1);

use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\APITimeoutException;
use App\Assessment\ClaudeError;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Queue\MaxAttemptsExceededException;

$request = fn () => new Request('POST', 'https://api.anthropic.com/v1/messages');

it('says in plain words what the API refused', function (int $status, string $said, string $shown) use ($request) {
    $body = json_encode(['type' => 'error', 'error' => ['type' => 'x', 'message' => $said]]);
    $e = APIStatusException::from($request(), new Response($status, [], $body));

    expect(ClaudeError::explain($e))->toContain($shown)->not->toContain('type:')->not->toContain((string) $status);
})->with([
    'wrong key' => [401, 'invalid x-api-key', 'does not accept the API key'],
    'no credits' => [400, 'Your credit balance is too low to access the Anthropic API.', 'credits are used up'],
    'unknown model' => [404, 'model: claude-nope', 'does not know that model'],
    'too many requests' => [429, 'rate limited', 'Try again in a minute'],
    'overloaded' => [529, 'Overloaded', 'overloaded or down'],
    'down' => [500, 'Internal server error', 'overloaded or down'],
    'something else' => [400, 'messages: text is too long', 'messages: text is too long'],
]);

it('says what to do when nothing came back at all', function () use ($request) {
    expect(ClaudeError::explain(new APIConnectionException($request())))->toContain('internet connection')
        ->and(ClaudeError::explain(new APITimeoutException($request())))->toContain('too long')
        ->and(ClaudeError::explain(new MaxAttemptsExceededException))->toContain('was closed')
        ->and(ClaudeError::explain(new RuntimeException('Told by us.')))->toBe('Told by us.')
        ->and(ClaudeError::explain(null))->toContain('Try again');
});
