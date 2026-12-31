<?php

declare(strict_types=1);

namespace App\Ai;

use App\Assessment\AiPaused;
use App\Usage\AiTask;

/**
 * A model that answers one prompt with JSON matching a schema. Callers depend on this, never on a provider's SDK.
 * The bound one is a MeteredGateway around the provider's adapter, so every call is paused and counted the same way.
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
interface LlmGateway
{
    /**
     * @param  string  $effort  low, medium or high: a hint each adapter maps to its own setting, or ignores
     * @param  array<string, mixed>  $schema  the JSON Schema the answer must match
     * @param  AiTask  $for  what the call is for, for the usage ledger
     *
     * @throws LlmException
     * @throws AiPaused
     */
    public function structured(string $model, string $effort, string $system, string $user, array $schema,
        AiTask $for): LlmAnswer;

    /**
     * The models the key can use: active and deprecated ones, not retired ones.
     *
     * @return list<Model>
     *
     * @throws LlmException
     */
    public function models(): array;
}
