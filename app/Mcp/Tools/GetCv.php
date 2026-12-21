<?php

namespace App\Mcp\Tools;

use App\Cv\SkillExtraction;
use App\Models\Profile;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('The owner\'s active CV: its version id, its text, the skills saved for it (null when not extracted yet), and how to extract them.')]
class GetCv extends Tool
{
    public function handle(Request $request): Response
    {
        $cv = Profile::current()->activeCv;
        if (! $cv) {
            return Response::error('No CV yet: the owner must upload one on the CV page of the app first.');
        }

        return Response::text(json_encode([
            'cv_version_id' => $cv->id,
            'label' => "v{$cv->number} · {$cv->label}",
            'skills' => $cv->skills,
            'how_to_extract_skills' => SkillExtraction::INSTRUCTIONS.' Save them with save-cv-skills.',
            'text' => $cv->text,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
