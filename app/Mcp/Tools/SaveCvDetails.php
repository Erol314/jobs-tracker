<?php

namespace App\Mcp\Tools;

use App\Cv\CvExtraction;
use App\Models\CvVersion;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Save what you read out of a CV version (from get-cv). It shows on the owner\'s job profile page as suggestions, and job checks match requirements against it.')]
class SaveCvDetails extends Tool
{
    public function handle(Request $request): Response
    {
        $input = $request->validate([
            'cv_version_id' => ['required', 'integer', 'exists:cv_versions,id'],
            'cv' => ['required', 'array'],
            'cv.skills' => ['required', 'array', 'min:1'],
        ]);

        // validate() keeps only the checked keys; normalize() checks every one of them instead.
        $cv = $request->get('cv');
        $version = CvExtraction::save(CvVersion::whereKey($input['cv_version_id'])->firstOrFail(), is_array($cv) ? $cv : []);
        $d = $version->details;
        $skills = array_column($d['skills'] ?? [], 'name');

        return Response::text('Saved: lives in '.($d['residence']['city'] ?? '?').', '.($d['residence']['country'] ?? '?')
            .'; '.count($skills).' skills ('.implode(', ', array_slice($skills, 0, 8)).'...); '
            .count($d['domains'] ?? []).' domains.');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'cv_version_id' => $schema->integer()->description('From get-cv.')->required(),
            'cv' => $schema->object()->description('What the CV says, shaped as get-cv describes.')->required(),
        ];
    }

    /** Publish the exact answer schema (nullable unions included), which the schema builder cannot express. */
    public function toArray(): array
    {
        $tool = parent::toArray();
        $tool['inputSchema']['properties']['cv'] = [...CvExtraction::schema(), 'description' => 'What the CV says.'];

        return $tool;
    }
}
