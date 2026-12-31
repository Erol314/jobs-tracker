<?php

declare(strict_types=1);

namespace App\Ai;

use App\Assessment\AiUse;
use App\Usage\AiTask;
use App\Usage\AiUsage;

/**
 * Wraps the provider's adapter: no call while AI use is paused or a budget is spent, and every answer goes into the
 * usage ledger. Done here once, so an adapter for a new provider cannot forget either.
 */
final readonly class MeteredGateway implements LlmGateway
{
    public function __construct(private LlmGateway $adapter) {}

    #[\Override]
    public function structured(string $model, string $effort, string $system, string $user, array $schema,
        AiTask $for): LlmAnswer
    {
        AiUse::ensureNotPaused(); // every API call passes here, so the owner's pause stops them all
        $started = microtime(true);
        $answer = $this->adapter->structured($model, $effort, $system, $user, $schema, $for);
        self::record($answer, $for, AiUsage::API, (int) round((microtime(true) - $started) * 1000));

        return $answer;
    }

    #[\Override]
    public function models(): array
    {
        return $this->adapter->models();
    }

    /** Writes an answer to the usage ledger; also for answers that came back another way, like in a batch. */
    public static function record(LlmAnswer $answer, AiTask $for, string $via, ?int $ms = null): void
    {
        AiUsage::record($for, $via, $answer->model, $answer->tokens, ms: $ms, stopReason: $answer->stopReason);
    }
}
