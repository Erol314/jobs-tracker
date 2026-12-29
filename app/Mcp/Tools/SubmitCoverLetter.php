<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Assessment\Assessments;
use App\CoverLetter\CoverLetterPrompt;
use App\CoverLetter\CoverLetters;
use App\Enums\AssessmentStatus;
use App\Models\CoverLetter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Save one cover letter you wrote. It shows on the job page at once, for the owner to edit and send.')]
class SubmitCoverLetter extends Tool
{
    use ExactProperty;

    public function handle(Request $request): Response
    {
        $request->validate([
            'cover_letter_id' => ['required', 'integer'],
            'model' => ['nullable', 'string', 'max:100'],
            'cover_letter' => ['required', 'array'],
            'cover_letter.letter' => ['required', 'string', 'max:20000'],
            'cover_letter.claims' => ['present', 'array'],
            'cover_letter.gaps' => ['present', 'array'],
            'cover_letter.posting_asks' => ['present', 'array'],
        ]);

        $id = $request->integer('cover_letter_id');
        $letter = CoverLetter::whereKey($id)->first();
        if ($letter === null || $letter->status !== AssessmentStatus::Waiting) {
            return Response::error("Cover letter {$id} is not waiting. "
                .'Call list-waiting-cover-letters for the current ones.');
        }

        $model = $request->string('model')->trim()->value();
        $model = Assessments::CLAUDE_CODE.($model !== '' ? " · {$model}" : '');
        CoverLetters::save($letter, $request->array('cover_letter'), $model);

        return Response::text('Saved. '.CoverLetter::where('status', AssessmentStatus::Waiting)->count()
            .' letter(s) still waiting.');
    }

    #[\Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'cover_letter_id' => $schema->integer()->description('From list-waiting-cover-letters.')->required(),
            'cover_letter' => $schema->object()->description('The letter and its notes, as the rules describe.')
                ->required(),
            'model' => $schema->string()->description('Your model id, e.g. claude-opus-5-5, shown on the job page.'),
        ];
    }

    /** Publish the exact answer schema, which the schema builder cannot express. */
    #[\Override]
    public function toArray(): array
    {
        $tool = parent::toArray();
        $tool['inputSchema'] = self::withProperty($tool['inputSchema'] ?? [], 'cover_letter', [
            ...CoverLetterPrompt::schema(),
            'description' => 'The letter and its notes, as the rules describe.',
        ]);

        return $tool;
    }
}
