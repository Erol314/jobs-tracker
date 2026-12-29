<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Assessment\AiUse;
use App\Cv\CvExtraction;
use App\Cv\KeywordSuggestions;
use App\Models\Profile;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('The owner\'s active CV: its version id, its text, what was read out of it (details: null when not read yet), the search keywords suggested from it (keyword_suggestions: null when none yet), and how to write both.')]
class GetCv extends Tool
{
    public function handle(Request $request): Response
    {
        if (AiUse::paused()) {
            return Response::error(AiUse::PAUSED_FOR_AGENTS);
        }
        $profile = Profile::current();
        $cv = $profile->activeCv;
        if ($cv === null) {
            return Response::error('No CV yet: the owner must upload one on the CV page of the app first.');
        }

        return Response::text(json_encode([
            'cv_version_id' => $cv->id,
            'label' => "v{$cv->number} · {$cv->label}",
            'details' => $cv->details,
            'how_to_extract' => CvExtraction::INSTRUCTIONS."\nSave the result with save-cv-details; its `cv` argument has this JSON schema:\n"
                .json_encode(CvExtraction::schema(), JSON_UNESCAPED_SLASHES),
            'keyword_suggestions' => $cv->keyword_suggestions,
            'how_to_suggest_keywords' => KeywordSuggestions::INSTRUCTIONS."\nWork from the details above (read the CV first when they are null) and these keywords in use:\n"
                .json_encode(['must_have_keywords' => $profile->must_have_keywords ?? [], 'must_not_keywords' => $profile->must_not_keywords ?? []], JSON_UNESCAPED_UNICODE)
                ."\nSave the result with save-keyword-suggestions; its `suggestions` argument has this JSON schema:\n"
                .json_encode(KeywordSuggestions::schema(), JSON_UNESCAPED_SLASHES),
            'text' => $cv->text,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    #[\Override]
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
