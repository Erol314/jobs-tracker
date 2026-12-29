<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Assessment\AiUse;
use App\Assessment\AssessmentSchema;
use App\Assessment\PromptBuilder;
use App\Enums\AssessmentStatus;
use App\Models\JobAssessment;
use App\Models\Profile;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('The rules for judging a job, the owner\'s profile and CV, and the JSON shape of an assessment. Call once before judging jobs.')]
class GetAssessmentInstructions extends Tool
{
    public function handle(Request $request, PromptBuilder $prompts): Response
    {
        if (AiUse::paused()) {
            return Response::error(AiUse::PAUSED_FOR_AGENTS);
        }
        $profile = Profile::current();
        if (! $profile->isComplete()) {
            return Response::error('The job profile is incomplete: the owner must set the country of residence and upload a CV in the app first.');
        }

        // These are judged with the profile and CV as they are now, whatever the owner changes before the verdicts.
        JobAssessment::where('status', AssessmentStatus::Waiting)->toBase()
            ->update(['profile_hash' => $profile->verdictHash()]);

        // The same text the API path sends as its system prompt, so both modes judge alike.
        return Response::text($prompts->system($profile)
            ."\n\nAnswer format: for each job call submit-assessment with `assessment` set to a JSON object matching "
            ."this schema exactly (every key present, null where unknown):\n"
            .json_encode(AssessmentSchema::schema(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    #[\Override]
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
