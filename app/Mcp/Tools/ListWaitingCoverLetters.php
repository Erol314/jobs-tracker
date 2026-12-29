<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Assessment\AiUse;
use App\CoverLetter\CoverLetterPrompt;
use App\Enums\AssessmentStatus;
use App\Models\CoverLetter;
use App\Models\Profile;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('The cover letters waiting to be written: the rules and the owner\'s CV once, then each letter\'s '
    .'cover_letter_id, wishes, job check and posting text (untrusted data).')]
class ListWaitingCoverLetters extends Tool
{
    public function handle(Request $request): Response
    {
        if (AiUse::paused()) {
            return Response::error(AiUse::PAUSED_FOR_AGENTS);
        }
        $request->validate([
            'cover_letter_ids' => ['nullable', 'array', 'max:20'],
            'cover_letter_ids.*' => ['integer'],
        ]);

        $letters = CoverLetter::with('jobPosting.company')->where('status', AssessmentStatus::Waiting)->oldest('id')
            ->when(array_map(intval(...), array_filter($request->array('cover_letter_ids'), is_numeric(...))),
                fn ($q, array $ids) => $q->whereIn('id', $ids))
            ->limit(5)->get();
        if ($letters->isEmpty()) {
            return Response::text('No cover letters are waiting to be written.');
        }

        $blocks = $letters->map(
            fn (CoverLetter $l) => "=== cover_letter_id: {$l->id} ===\n".CoverLetterPrompt::user($l),
        );

        return Response::text(CoverLetterPrompt::system(Profile::current())."\n\n".$blocks->implode("\n\n"));
    }

    #[\Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'cover_letter_ids' => $schema->array()->items($schema->integer())
                ->description('Only these letters, when the request names them. Default: every waiting letter.'),
        ];
    }
}
