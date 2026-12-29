<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Assessment\Assessments;
use App\Enums\AssessmentStatus;
use App\Models\PracticeSet;
use App\Practice\QuestionPrompt;
use App\Practice\Questions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Save one set of interview practice questions you wrote. They show on the job page at once.')]
class SubmitPracticeQuestions extends Tool
{
    use ExactProperty;

    public function handle(Request $request): Response
    {
        $request->validate([
            'practice_set_id' => ['required', 'integer'],
            'model' => ['nullable', 'string', 'max:100'],
            'questions' => ['required', 'array'],
            'questions.questions' => ['required', 'array', 'max:30'],
        ]);

        $id = $request->integer('practice_set_id');
        $set = PracticeSet::whereKey($id)->first();
        if ($set === null || $set->status !== AssessmentStatus::Waiting) {
            return Response::error("Practice set {$id} is not waiting. "
                .'Call list-waiting-practice-sets for the current ones.');
        }

        $model = $request->string('model')->trim()->value();
        $model = Assessments::CLAUDE_CODE.($model !== '' ? " · {$model}" : '');
        $saved = Questions::save($set, $request->array('questions'), $model);
        if ($saved === 0) {
            return Response::error('No question was complete and new: each needs a known type, a question and '
                .'points, and must not repeat one the job already has.');
        }

        return Response::text("Saved {$saved} question(s). "
            .PracticeSet::where('status', AssessmentStatus::Waiting)->count().' set(s) still waiting.');
    }

    #[\Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'practice_set_id' => $schema->integer()->description('From list-waiting-practice-sets.')->required(),
            'questions' => $schema->object()->description('The questions, as the rules describe.')->required(),
            'model' => $schema->string()->description('Your model id, e.g. claude-opus-5-5, shown on the job page.'),
        ];
    }

    /** Publish the exact answer schema, which the schema builder cannot express. */
    #[\Override]
    public function toArray(): array
    {
        $tool = parent::toArray();
        $tool['inputSchema'] = self::withProperty($tool['inputSchema'] ?? [], 'questions', [
            ...QuestionPrompt::schema(),
            'description' => 'The questions, as the rules describe.',
        ]);

        return $tool;
    }
}
