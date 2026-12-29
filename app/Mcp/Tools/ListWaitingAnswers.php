<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Assessment\AiUse;
use App\Enums\AssessmentStatus;
use App\Models\PracticeAttempt;
use App\Models\Profile;
use App\Practice\GradePrompt;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('The interview practice answers waiting to be graded: the grading rules and the owner\'s CV once, '
    .'then each answer\'s practice_attempt_id, its question with the points to cover, and the answer.')]
class ListWaitingAnswers extends Tool
{
    public function handle(Request $request): Response
    {
        if (AiUse::paused()) {
            return Response::error(AiUse::PAUSED_FOR_AGENTS);
        }
        $request->validate([
            'practice_attempt_ids' => ['nullable', 'array', 'max:50'],
            'practice_attempt_ids.*' => ['integer'],
        ]);

        $attempts = PracticeAttempt::with('practiceItem')->where('status', AssessmentStatus::Waiting)->oldest('id')
            ->when(array_map(intval(...), array_filter($request->array('practice_attempt_ids'), is_numeric(...))),
                fn ($q, array $ids) => $q->whereIn('id', $ids))
            ->limit(10)->get();
        if ($attempts->isEmpty()) {
            return Response::text('No practice answers are waiting to be graded.');
        }

        $blocks = $attempts->map(
            fn (PracticeAttempt $a) => "=== practice_attempt_id: {$a->id} ===\n".GradePrompt::user($a),
        );

        return Response::text(GradePrompt::system(Profile::current())."\n\n".$blocks->implode("\n\n"));
    }

    #[\Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'practice_attempt_ids' => $schema->array()->items($schema->integer())
                ->description('Only these answers, when the request names them. Default: every waiting answer.'),
        ];
    }
}
