<?php

declare(strict_types=1);

use App\Assessment\Verdict\Verdict;
use App\Usage\AnthropicPrices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/** What a faked Claude Code run prints at the end: its JSON result line. */
function claudeCodeResult(string $result = 'done', bool $isError = false): FakeProcessResult
{
    return Process::result(json_encode(['is_error' => $isError, 'result' => $result], JSON_THROW_ON_ERROR));
}

/** A new empty file in the temp folder, for a test that deletes it afterwards. */
function tempFile(string $prefix): string
{
    $path = tempnam(sys_get_temp_dir(), $prefix);
    if ($path === false) {
        throw new RuntimeException('Could not create a file in '.sys_get_temp_dir());
    }

    return $path;
}

/**
 * Every warning logged from now on, in order: `$warnings = logWarnings();`, then read `$warnings->getArrayCopy()`.
 *
 * @return ArrayObject<int, string>
 */
function logWarnings(): ArrayObject
{
    $warnings = new ArrayObject;
    Log::listen(function (MessageLogged $e) use ($warnings) {
        if ($e->level === 'warning') {
            $warnings[] = $e->message;
        }
    });

    return $warnings;
}

/** Claude's answer read as the app reads it (Verdict::fromAnswer). */
function readVerdict(array $answer): Verdict
{
    return Verdict::fromAnswer($answer, 'test');
}

/** The saved copy of Anthropic's price page. */
function pricePage(): string
{
    return (string) file_get_contents(database_path('data/anthropic-pricing.md'));
}

/** Anthropic's prices from the saved copy of its price page, as the daily check would store them. */
function anthropicPrices(): void
{
    AnthropicPrices::read(pricePage());
}
