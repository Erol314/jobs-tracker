<?php

declare(strict_types=1);

use Anthropic\Core\Exceptions\APIConnectionException;
use App\Assessment\AssessmentRecorder;
use App\Assessment\Assessments;
use App\Assessment\ClaudeGateway;
use App\Enums\AssessmentStatus;
use App\Enums\Eligibility;
use App\Enums\SkipReason;
use App\Enums\Stage;
use App\Jobs\AssessJobPosting;
use App\Models\AppSetting;
use App\Models\CompanyHiringFact;
use App\Models\JobAssessment;
use App\Models\JobPosting;
use App\Models\Profile;
use GuzzleHttp\Psr7\Request;

function assessmentData(array $overrides = []): array
{
    return array_replace_recursive([
        'company_name' => 'Xebia',
        'job_title' => 'Senior PHP Fullstack Engineer',
        'location_text' => 'Romania',
        'eligibility' => ['verdict' => 'eligible', 'reason' => 'Hires contractors anywhere in Europe.', 'quote' => 'B2B contracts welcome.'],
        'remote_policy' => ['type' => 'remote_regions', 'allowed_regions' => ['Europe']],
        'contract_types' => ['contractor'],
        'visa_sponsorship' => 'unknown',
        'relocation' => 'no',
        'languages_required' => ['English'],
        'salary' => ['min' => null, 'max' => null, 'currency' => null, 'period' => null],
        'seniority' => 'senior',
        'stack' => ['matched' => ['PHP', 'Laravel'], 'missing' => []],
        'red_flags' => [],
        'fit_score' => 82,
        'summary' => 'Strong fit.',
        'company_fact' => ['can_hire' => true, 'routes' => ['contractor'], 'evidence' => 'We work with contractors across Europe.'],
    ], $overrides);
}

function gatewayReturns(array $data, string $stopReason = 'end_turn'): void
{
    test()->mock(ClaudeGateway::class)->shouldReceive('structured')->once()
        ->andReturn(['stop_reason' => $stopReason, 'data' => $data]);
}

beforeEach(function () {
    Profile::current()->update([
        'residence_country' => 'RS', 'citizenships' => ['RS'], 'cv_text' => 'Senior PHP developer',
        'hiring_routes' => [['route' => 'contractor', 'notes' => 'via own company']],
    ]);
    AppSetting::current()->update(['claude_api_key' => 'sk-ant-test', 'assessment_mode' => 'api']);
    $this->job = JobPosting::create(['description' => 'Senior PHP Fullstack Engineer at Xebia...']);
});

it('stores a successful assessment and applies it to the job', function () {
    gatewayReturns(assessmentData());

    $a = Assessments::queue($this->job)->fresh();
    $job = $this->job->fresh();

    expect($a->status)->toBe(AssessmentStatus::Done)
        ->and($a->model)->toBe('claude-haiku-5-5')
        ->and($a->eligibility)->toBe(Eligibility::Eligible)
        ->and($a->fit_score)->toBe(82)
        ->and($a->data['eligibility']['quote'])->toBe('B2B contracts welcome.')
        ->and($a->called_at)->not->toBeNull()
        ->and($job->title)->toBe('Senior PHP Fullstack Engineer')
        ->and($job->location_text)->toBe('Romania')
        ->and($job->company->name)->toBe('Xebia')
        ->and($job->skip_reason)->toBeNull();

    $fact = CompanyHiringFact::sole();
    expect($fact->country)->toBe('RS')
        ->and($fact->can_hire)->toBeTrue()
        ->and($fact->source)->toBe('claude')
        ->and($fact->job_posting_id)->toBe($job->id);
});

it('remembers the profile the check was sent with, though it changed while Claude answered', function () {
    $sentWith = Profile::current()->verdictHash();
    test()->mock(ClaudeGateway::class)->shouldReceive('structured')->once()->andReturnUsing(function () {
        Profile::current()->update(['cv_text' => 'a newer CV']);

        return ['stop_reason' => 'end_turn', 'data' => assessmentData()];
    });

    expect(Assessments::queue($this->job)->fresh()->profile_hash)->toBe($sentWith)
        ->and(Profile::current()->verdictHash())->not->toBe($sentWith);
});

it('keeps fields the job already has', function () {
    $this->job->update(['title' => 'Given title']);
    gatewayReturns(assessmentData());

    Assessments::queue($this->job);

    expect($this->job->fresh()->title)->toBe('Given title');
});

it('skips a not eligible job', function () {
    gatewayReturns(assessmentData(['eligibility' => ['verdict' => 'not_eligible'], 'company_fact' => null]));

    Assessments::queue($this->job);

    expect($this->job->fresh()->skip_reason)->toBe(SkipReason::NotEligible)
        ->and(CompanyHiringFact::count())->toBe(0);
});

it('does not re-skip a job the user overrode', function () {
    $this->job->update(['overridden_at' => now()]);
    gatewayReturns(assessmentData(['eligibility' => ['verdict' => 'not_eligible']]));

    Assessments::queue($this->job);

    expect($this->job->fresh()->skip_reason)->toBeNull();
});

it('does not take a job the owner already works on off the board', function () {
    $this->job->update(['stage' => Stage::Applied]);
    gatewayReturns(assessmentData(['eligibility' => ['verdict' => 'not_eligible']]));

    Assessments::queue($this->job);

    expect($this->job->fresh()->skip_reason)->toBeNull()
        ->and($this->job->latestAssessment()->first()->eligibility)->toBe(Eligibility::NotEligible);
});

it('leaves a job on the board that the owner moved while Claude was reading it', function () {
    $check = $this->job->assessments()->create(['model' => 'claude-haiku-5-5', 'status' => 'queued']);
    $check->load('jobPosting');
    JobPosting::find($this->job->id)->update(['stage' => Stage::Applied]);

    $answer = assessmentData(['eligibility' => ['verdict' => 'not_eligible']]);
    app(AssessmentRecorder::class)->record($check, readVerdict($answer));

    expect($this->job->fresh()->skip_reason)->toBeNull()
        ->and($this->job->fresh()->stage)->toBe(Stage::Applied);
});

it('clears an earlier not eligible skip when a re-check finds it eligible', function () {
    $this->job->update(['skip_reason' => SkipReason::NotEligible]);
    gatewayReturns(assessmentData());

    Assessments::queue($this->job);

    expect($this->job->fresh()->skip_reason)->toBeNull();
});

it('treats a refusal as unclear', function () {
    gatewayReturns([], 'refusal');

    $a = Assessments::queue($this->job)->fresh();

    expect($a->status)->toBe(AssessmentStatus::Done)
        ->and($a->eligibility)->toBe(Eligibility::Unclear)
        ->and($a->data['eligibility']['reason'])->toBe('Claude declined to assess this posting')
        ->and($this->job->fresh()->skip_reason)->toBeNull();
});

it('records an API failure without throwing', function () {
    $this->mock(ClaudeGateway::class)->shouldReceive('structured')->once()
        ->andThrow(new APIConnectionException(new Request('POST', 'https://api.anthropic.com/v1/messages'), message: 'Connection failed: timeout'));

    $a = Assessments::queue($this->job)->fresh();

    expect($a->status)->toBe(AssessmentStatus::Failed)
        ->and($a->error)->toContain('Check your internet connection')
        ->and($this->job->fresh()->skip_reason)->toBeNull();
});

it('fails with a hint when no api key is set', function () {
    AppSetting::current()->update(['claude_api_key' => null]);
    $this->mock(ClaudeGateway::class)->shouldNotReceive('structured');

    $a = Assessments::queue($this->job)->fresh();

    expect($a->status)->toBe(AssessmentStatus::Failed)
        ->and($a->error)->toBe('Add your Claude API key in Settings → Claude.');
});

it('fails with a hint when the profile is incomplete', function () {
    Profile::current()->update(['cv_text' => null]);
    $this->mock(ClaudeGateway::class)->shouldNotReceive('structured');

    $a = Assessments::queue($this->job)->fresh();

    expect($a->status)->toBe(AssessmentStatus::Failed)
        ->and($a->error)->toBe('Complete your job profile (country of residence and CV) first.');
});

it('waits for tomorrow when the daily limit is reached', function () {
    AppSetting::current()->update(['max_assessments_per_day' => 2]);
    $other = JobPosting::create(['description' => 'other']);
    $other->assessments()->createMany([
        ['model' => 'm', 'status' => 'done', 'called_at' => now()],
        ['model' => 'm', 'status' => 'done', 'called_at' => now()],
    ]);
    $gateway = Mockery::mock(ClaudeGateway::class);
    $gateway->shouldNotReceive('structured');
    $a = $this->job->assessments()->create(['model' => 'claude-haiku-5-5', 'status' => 'queued']);

    $queued = (new AssessJobPosting($a->id))->withFakeQueueInteractions();
    $queued->handle($gateway);

    $queued->assertReleased();
    expect($a->fresh()->status)->toBe(AssessmentStatus::Queued)
        ->and($a->fresh()->error)->toBe('Waiting: daily limit reached');
});

it('uses low effort for the default model and medium for opus', function () {
    $gateway = $this->mock(ClaudeGateway::class);
    $gateway->shouldReceive('structured')->once()
        ->withArgs(fn ($key, $model, $effort) => $model === 'claude-haiku-5-5' && $effort === 'low')
        ->andReturn(['stop_reason' => 'end_turn', 'data' => assessmentData()]);
    $gateway->shouldReceive('structured')->once()
        ->withArgs(fn ($key, $model, $effort) => $model === 'claude-opus-5-5' && $effort === 'medium')
        ->andReturn(['stop_reason' => 'end_turn', 'data' => assessmentData()]);

    Assessments::queue($this->job);
    Assessments::queue($this->job, 'claude-opus-5-5');

    expect(JobAssessment::where('status', 'done')->count())->toBe(2);
});
