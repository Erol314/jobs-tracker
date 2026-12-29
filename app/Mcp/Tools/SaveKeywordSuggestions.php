<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Cv\KeywordSuggestions;
use App\Models\CvVersion;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Save the search keywords you suggest for a CV version (see how_to_suggest_keywords in get-cv). The owner picks from them on the job profile page.')]
class SaveKeywordSuggestions extends Tool
{
    use ExactProperty;

    public function handle(Request $request): Response
    {
        $request->validate([
            'cv_version_id' => ['required', 'integer', 'exists:cv_versions,id'],
            'suggestions' => ['required', 'array'],
        ]);
        $version = CvVersion::whereKey($request->integer('cv_version_id'))->firstOrFail();
        $version = KeywordSuggestions::save($version, $request->array('suggestions'));
        $s = $version->keyword_suggestions ?? KeywordSuggestions::normalize([]);

        return Response::text('Saved: '.count($s['must_have']).' must-have ('.implode(', ', array_column($s['must_have'], 'keyword')).'), '
            .count($s['too_broad']).' too broad, '.count($s['must_not']).' must-not ('.implode(', ', array_column($s['must_not'], 'keyword')).').');
    }

    #[\Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'cv_version_id' => $schema->integer()->description('From get-cv.')->required(),
            'suggestions' => $schema->object()->description('The suggested keywords, shaped as get-cv describes.')->required(),
        ];
    }

    /** Publish the exact answer schema, which the schema builder cannot express. */
    #[\Override]
    public function toArray(): array
    {
        $tool = parent::toArray();
        $tool['inputSchema'] = self::withProperty($tool['inputSchema'] ?? [], 'suggestions', [
            ...KeywordSuggestions::schema(),
            'description' => 'The suggested keywords.',
        ]);

        return $tool;
    }
}
