<?php

namespace App\Mcp\Tools;

use App\Cv\SkillExtraction;
use App\Models\CvVersion;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Save the skills extracted from a CV version (from get-cv). They show on the owner\'s job profile page.')]
class SaveCvSkills extends Tool
{
    public function handle(Request $request): Response
    {
        $input = $request->validate([
            'cv_version_id' => ['required', 'integer', 'exists:cv_versions,id'],
            'skills' => ['required', 'array', 'min:1'],
            'skills.*' => ['string'],
        ]);
        $skills = SkillExtraction::clean($input['skills']);
        CvVersion::findOrFail($input['cv_version_id'])->update(['skills' => $skills]);

        return Response::text('Saved '.count($skills).' skills: '.implode(', ', $skills).'.');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'cv_version_id' => $schema->integer()->description('From get-cv.')->required(),
            'skills' => $schema->array()->items($schema->string())->description('Most important first, at most '.SkillExtraction::MAX.'.')->required(),
        ];
    }
}
