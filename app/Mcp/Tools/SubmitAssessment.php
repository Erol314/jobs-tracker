<?php

namespace App\Mcp\Tools;

use App\Assessment\AssessmentRecorder;
use App\Assessment\Assessments;
use App\Assessment\AssessmentSchema;
use App\Enums\AssessmentStatus;
use App\Enums\Eligibility;
use App\Models\JobAssessment;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Save the verdict for one waiting job. The board updates at once: a job the owner cannot be hired for is auto-skipped.')]
class SubmitAssessment extends Tool
{
    public function handle(Request $request, AssessmentRecorder $recorder): Response
    {
        $input = $request->validate([
            'assessment_id' => ['required', 'integer'],
            'model' => ['nullable', 'string', 'max:100'],
            'assessment' => ['required', 'array'],
            'assessment.eligibility' => ['required', 'array'],
            'assessment.eligibility.verdict' => ['required', Rule::enum(Eligibility::class)],
            'assessment.eligibility.reason' => ['required', 'string', 'max:2000'],
            'assessment.eligibility.quote' => ['nullable', 'string', 'max:2000'],
            'assessment.fit_score' => ['required', 'integer', 'between:0,100'],
            'assessment.requirements' => ['nullable', 'array'],
            'assessment.domain_overlap' => ['nullable', 'array'],
            'assessment.summary' => ['nullable', 'string', 'max:2000'],
            'assessment.company_name' => ['nullable', 'string', 'max:255'],
            'assessment.job_title' => ['nullable', 'string', 'max:255'],
            'assessment.location_text' => ['nullable', 'string', 'max:255'],
            'assessment.company_fact' => ['nullable', 'array'],
            'assessment.company_fact.can_hire' => ['required_with:assessment.company_fact', 'boolean'],
        ]);

        $assessment = JobAssessment::with('jobPosting')->whereKey($input['assessment_id'])->first();
        if (! $assessment || $assessment->status !== AssessmentStatus::Waiting) {
            return Response::error("Assessment {$input['assessment_id']} is not waiting for a check. Call list-waiting-jobs for the current ones.");
        }

        // Keep only the keys the app knows, so stray output never reaches the job page.
        // validate() returns only the keys it has rules for, so read the whole answer; then keep the known keys.
        $data = array_intersect_key((array) $request->get('assessment'), AssessmentSchema::schema()['properties']);
        $model = Assessments::CLAUDE_CODE.(filled($input['model'] ?? null) ? ' · '.$input['model'] : '');
        $recorder->record($assessment, $data, $model);

        $left = JobAssessment::where('status', AssessmentStatus::Waiting)->count();

        return Response::text("Saved: {$data['eligibility']['verdict']}, fit {$assessment->fit_score} (computed from the requirements). {$left} job(s) still waiting.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'assessment_id' => $schema->integer()->description('From list-waiting-jobs.')->required(),
            'assessment' => $schema->object()->description('The assessment, shaped as get-assessment-instructions describes.')->required(),
            'model' => $schema->string()->description('Your model id, e.g. claude-opus-5-5, shown on the job page.'),
        ];
    }

    /** Publish the exact assessment schema (nullable unions included), which the schema builder cannot express. */
    public function toArray(): array
    {
        $tool = parent::toArray();
        $tool['inputSchema']['properties']['assessment'] = [
            ...AssessmentSchema::schema(),
            'description' => 'The assessment of this job.',
        ];

        return $tool;
    }
}
