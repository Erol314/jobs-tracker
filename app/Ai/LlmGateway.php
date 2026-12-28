<?php

namespace App\Ai;

/** Contract for API-based LLM providers (Anthropic, OpenAI-compatible, etc.). */
interface LlmGateway
{
    /**
     * Send a prompt expecting JSON matching $schema.
     *
     * @param  array<string, mixed>  $schema
     * @return array{status: 'ok'|'refused'|'empty', data: array<string, mixed>|null, stop_reason: string}
     *
     * @throws LlmException
     */
    public function structured(string $model, string $effort, string $system, string $user, array $schema): array;

    /**
     * Models available from this provider.
     *
     * @return list<array{
     *     id: string,
     *     name: string,
     *     line: string|null,
     *     deprecated: bool,
     *     retires_at: string|null,
     *     price: array{0: float|int, 1: float|int}|null,
     *     created_at?: string,
     * }>
     *
     * @throws LlmException
     */
    public function models(): array;
}
