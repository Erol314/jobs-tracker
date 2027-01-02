<?php

declare(strict_types=1);

namespace App\Demo;

use App\Ai\AnswerStatus;
use App\Ai\LlmAnswer;
use App\Ai\LlmGateway;
use App\Assessment\ClaudeModels;
use App\Models\Profile;
use App\Usage\AiTask;

/**
 * The AI of the demo (DEMO_MODE): answers at once, with no network and no key, from DemoAnswers. Bound in place of the
 * provider's adapter, still inside MeteredGateway, so pausing, budgets and the usage ledger work as with Claude.
 */
final readonly class DemoGateway implements LlmGateway
{
    #[\Override]
    public function structured(string $model, string $effort, string $system, string $user, array $schema,
        AiTask $for): LlmAnswer
    {
        $part = $for->parts[0];
        $cv = (string) Profile::current()->cv_text;

        return new LlmAnswer(AnswerStatus::Ok, DemoAnswers::for($part['action'], $user, $part['job'], $cv),
            'end_turn', $model, [
                // About what Claude would count: a token is ~4 characters
                'input' => intdiv(strlen($system.$user), 4), 'output' => 400, 'cache_write' => 0, 'cache_read' => 0,
            ]);
    }

    #[\Override]
    public function models(): array
    {
        return array_values(array_map(fn (array $model): array => $model + ['deprecated' => false, 'retires_at' => null,
            'created_at' => '2026-01-01T00:00:00Z'], ClaudeModels::BUILT_IN));
    }
}
