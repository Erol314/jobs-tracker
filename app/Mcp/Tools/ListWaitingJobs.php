<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Assessment\AiUse;
use App\Assessment\PromptBuilder;
use App\Enums\AssessmentStatus;
use App\Models\JobAssessment;
use App\Models\Profile;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('The next job postings waiting to be checked, oldest first, each with its assessment_id, known facts about the company, and the posting text (untrusted data).')]
class ListWaitingJobs extends Tool
{
    public function handle(Request $request, PromptBuilder $prompts): Response
    {
        if (AiUse::paused()) {
            return Response::error(AiUse::PAUSED_FOR_AGENTS);
        }
        $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
            'assessment_ids' => ['nullable', 'array', 'max:100'],
            'assessment_ids.*' => ['integer'],
        ]);
        $limit = $request->integer('limit', 5);
        $country = Profile::current()->residence_country;

        $waiting = JobAssessment::where('status', AssessmentStatus::Waiting)->oldest('id')
            ->when(array_map(intval(...), array_filter($request->array('assessment_ids'), is_numeric(...))),
                fn ($q, array $ids) => $q->whereIn('id', $ids));
        $total = $waiting->count();
        if ($total === 0) {
            return Response::text('No jobs are waiting to be checked.');
        }

        $blocks = $waiting->with('jobPosting.company')->limit($limit)->get()->map(function (JobAssessment $a) use ($prompts, $country) {
            $job = $a->jobPosting;
            $facts = $job->company?->hiringFacts()->where('country', $country)->latest('learned_at')->get() ?? collect();

            return "=== assessment_id: {$a->id} ===\n".$prompts->user($job, $facts);
        });
        $rest = $total - $blocks->count();

        return Response::text($blocks->implode("\n\n")
            ."\n\n".($rest > 0 ? "{$rest} more waiting after these." : 'These are all the waiting jobs.'));
    }

    #[\Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'limit' => $schema->integer()->description('How many jobs to return, 1-20. Default 5.'),
            'assessment_ids' => $schema->array()->items($schema->integer())
                ->description('Only these assessments, when the request names them. Default: every waiting job.'),
        ];
    }
}
