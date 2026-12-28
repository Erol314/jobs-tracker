<?php

namespace App\Ai;

/** Contract for local agent CLIs running on the owner's subscription with only this app's MCP tools. */
interface AgentCli
{
    /** Seconds one run may take before it is stopped. */
    public const TIMEOUT = 1200;

    /** Full path to the executable, or null when not found. */
    public function binary(): ?string;

    /** Runs one prompt to completion. Returns null on success, or an actionable error message. */
    public function run(string $prompt, ?string $model = null): ?string;
}
