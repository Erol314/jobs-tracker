<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Assessment\Assessments;
use App\Enums\AssessmentStatus;
use App\Models\PracticeAttempt;
use App\Practice\GradePrompt;
use App\Practice\Grading;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Save the grade of one interview practice answer. It shows on the job page at once.')]
class SubmitGrade extends Tool
{
    use ExactProperty;

    public function handle(Request $request): Response
    {
        $request->validate([
            'practice_attempt_id' => ['required', 'integer'],
            'model' => ['nullable', 'string', 'max:100'],
            'grade' => ['required', 'array'],
        ]);

        $id = $request->integer('practice_attempt_id');
        $attempt = PracticeAttempt::whereKey($id)->first();
        if ($attempt === null || $attempt->status !== AssessmentStatus::Waiting) {
            return Response::error("Answer {$id} is not waiting. Call list-waiting-answers for the current ones.");
        }

        $model = $request->string('model')->trim()->value();
        $model = Assessments::CLAUDE_CODE.($model !== '' ? " · {$model}" : '');
        if (! Grading::save($attempt, $request->array('grade'), $model)) {
            return Response::error('The grade needs a score from 1 to 4.');
        }

        return Response::text('Saved. '.PracticeAttempt::where('status', AssessmentStatus::Waiting)->count()
            .' answer(s) still waiting.');
    }

    #[\Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'practice_attempt_id' => $schema->integer()->description('From list-waiting-answers.')->required(),
            'grade' => $schema->object()->description('The grade, as the rules describe.')->required(),
            'model' => $schema->string()->description('Your model id, e.g. claude-opus-5-5, shown on the job page.'),
        ];
    }

    /** Publish the exact answer schema, which the schema builder cannot express. */
    #[\Override]
    public function toArray(): array
    {
        $tool = parent::toArray();
        $tool['inputSchema'] = self::withProperty($tool['inputSchema'] ?? [], 'grade', [
            ...GradePrompt::schema(),
            'description' => 'The grade, as the rules describe.',
        ]);

        return $tool;
    }
}
