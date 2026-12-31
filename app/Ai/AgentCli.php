<?php

declare(strict_types=1);

namespace App\Ai;

use App\Assessment\AiPaused;
use App\Usage\AiTask;

/**
 * A signed-in agent program on this machine (today Claude Code) that does the work through this app's MCP tools:
 * it reads the waiting work and saves its answers itself, so a run only has to start it and report what went wrong.
 * It may use only those tools: no shell, files or web, since posting and email text is untrusted (#57).
 * Unlike an LlmGateway, a runner checks the pause and writes the usage ledger itself: only it can stop the program
 * mid-run and read the usage the program reports.
 */
interface AgentCli
{
    /** Seconds one run may take before it is stopped. */
    public const TIMEOUT = 1200;

    /** The program to run, or null when it is not found on this computer. */
    public function binary(): ?string;

    /**
     * Runs one prompt to the end. Returns null on success, otherwise what went wrong, in a line the owner can act on.
     *
     * @param  AiTask  $for  what the run is for, for the usage ledger
     *
     * @throws AiPaused
     */
    #[\NoDiscard]
    public function run(string $prompt, AiTask $for, ?string $model = null): ?string;
}
