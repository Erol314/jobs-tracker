<?php

declare(strict_types=1);

namespace App\Assessment;

use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\APITimeoutException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\InternalServerException;
use Anthropic\Core\Exceptions\NotFoundException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
use Throwable;

/** What went wrong with a call to Claude, in words the owner can act on instead of the API's own. */
final class ClaudeError
{
    public static function explain(?Throwable $e): string
    {
        // The API's sentence by itself, without the codes and ids around it.
        $raw = trim((string) ($e instanceof APIStatusException && filled($e->getAPIMessage())
            ? $e->getAPIMessage()
            : $e?->getMessage()));

        return match (true) {
            $e instanceof PaymentRequiredException, str_contains($raw, 'credit balance') => 'Your Claude API credits '
                .'are used up. Add some in the Claude Console, then try again.',
            $e instanceof AuthenticationException => 'Claude does not accept the API key. '
                .'Check it in Settings → Claude.',
            $e instanceof PermissionDeniedException => 'Your API key may not do that. '
                .'Check the key and the model in Settings → Claude.',
            $e instanceof NotFoundException => 'Claude does not know that model. '
                .'Choose another one in Settings → Claude.',
            $e instanceof RateLimitException => 'Claude got too many requests at once. '
                .'Try again in a minute.',
            $e instanceof InternalServerException => 'Claude is overloaded or down at the moment. '
                .'Try again in a few minutes.',
            $e instanceof APITimeoutException => 'Claude took too long to answer. Try again.',
            $e instanceof APIConnectionException => 'Claude could not be reached. '
                .'Check your internet connection and try again.',
            $e instanceof TimeoutExceededException => 'It took too long and was stopped. Try again.',
            $e instanceof MaxAttemptsExceededException => 'The app was closed before this was done. '
                .'Try again.',
            default => $raw === '' ? 'It stopped without saying why. Try again.' : $raw,
        };
    }
}
