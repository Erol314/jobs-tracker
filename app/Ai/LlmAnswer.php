<?php

declare(strict_types=1);

namespace App\Ai;

use App\Usage\AiUsage;

/**
 * One answer from a model: the JSON the schema asked for, and what the usage ledger needs.
 *
 * @phpstan-import-type Tokens from AiUsage
 */
final readonly class LlmAnswer
{
    /**
     * @param  array<mixed>|null  $data  the decoded JSON; null when the answer had none
     * @param  string  $stopReason  the provider's own word for why the answer ended, for messages and the ledger
     * @param  string  $model  the model that answered, which may not be the one asked
     * @param  Tokens  $tokens
     */
    public function __construct(
        public AnswerStatus $status,
        public ?array $data,
        public string $stopReason,
        public string $model,
        public array $tokens,
    ) {}
}
