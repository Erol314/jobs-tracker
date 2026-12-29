<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Assessment\AiUse;
use App\Enums\AssessmentStatus;
use App\Models\PracticeSet;
use App\Models\Profile;
use App\Practice\QuestionPrompt;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('The sets of interview practice questions waiting to be written: the rules and the owner\'s CV once, '
    .'then each set\'s practice_set_id, interview round, job check, the questions already made and the posting text '
    .'(untrusted data).')]
class ListWaitingPracticeSets extends Tool
{
    public function handle(Request $request): Response
    {
        if (AiUse::paused()) {
            return Response::error(AiUse::PAUSED_FOR_AGENTS);
        }
        $request->validate([
            'practice_set_ids' => ['nullable', 'array', 'max:20'],
            'practice_set_ids.*' => ['integer'],
        ]);

        $sets = PracticeSet::with('jobPosting.company')->where('status', AssessmentStatus::Waiting)->oldest('id')
            ->when(array_map(intval(...), array_filter($request->array('practice_set_ids'), is_numeric(...))),
                fn ($q, array $ids) => $q->whereIn('id', $ids))
            ->limit(3)->get();
        if ($sets->isEmpty()) {
            return Response::text('No practice questions are waiting to be written.');
        }

        $blocks = $sets->map(fn (PracticeSet $s) => "=== practice_set_id: {$s->id} ===\n".QuestionPrompt::user($s));

        return Response::text(QuestionPrompt::system(Profile::current())."\n\n".$blocks->implode("\n\n"));
    }

    #[\Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'practice_set_ids' => $schema->array()->items($schema->integer())
                ->description('Only these sets, when the request names them. Default: every waiting set.'),
        ];
    }
}
