<?php

use App\Assessment\Verdict\Verdict;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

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
