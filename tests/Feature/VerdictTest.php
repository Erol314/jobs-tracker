<?php

declare(strict_types=1);

use App\Assessment\AssessmentRecorder;
use App\Assessment\Assessments;
use App\Assessment\Verdict\Verdict;
use App\Enums\AssessmentStatus;
use App\Enums\Eligibility;
use App\Models\JobAssessment;
use App\Models\JobPosting;
use App\Models\Profile;
use Illuminate\Support\Facades\Queue;

/** A full answer, as the API sends it: every key of the schema. */
function fullAnswer(): array
{
    return [
        'company_name' => 'Acme', 'job_title' => 'Laravel Developer', 'location_text' => 'Remote, Europe',
        'eligibility' => [
            'verdict' => 'eligible', 'reason' => 'Hires contractors in Europe.', 'quote' => 'B2B welcome',
        ],
        'remote_policy' => ['type' => 'remote_regions', 'allowed_regions' => ['Europe']],
        'work_location' => ['city' => null, 'country' => null],
        'company_country' => 'NL',
        'timezone_requirement' => ['utc_from' => -1, 'utc_to' => 2.5, 'quote' => 'CET hours'],
        'contract_types' => ['contractor'], 'visa_sponsorship' => 'unknown', 'relocation' => 'no',
        'languages_required' => ['English'],
        'salary' => ['min' => 50000, 'max' => 70000, 'currency' => 'EUR', 'period' => 'year'],
        'seniority' => 'senior',
        'requirements' => [
            [
                'text' => 'Laravel', 'importance' => 'must', 'category' => 'skill', 'match' => 'strong',
                'evidence' => '5 years',
            ],
        ],
        'domain_overlap' => ['SaaS'], 'red_flags' => [], 'fit_score' => 80, 'summary' => 'Good fit.',
        'company_fact' => ['can_hire' => true, 'routes' => ['contractor'], 'evidence' => 'Contractors across Europe.'],
    ];
}

it('stores a full answer exactly as it was sent, with the fit and location added', function () {
    Queue::fake();
    Profile::current()->update(['residence_country' => 'RS']);
    $a = Assessments::queue(JobPosting::create(['source' => 'manual', 'title' => 'Dev', 'description' => 'PHP']));

    app(AssessmentRecorder::class)->record($a, readVerdict(fullAnswer()));

    $data = $a->refresh()->data ?? [];
    expect(array_diff_key($data, array_flip(['fit', 'location'])))->toEqual(fullAnswer())
        ->and(array_keys($data))->toBe([...array_keys(fullAnswer()), 'fit', 'location']);
});

it('keeps an answer whose only problem is an optional field, without that field, and logs it', function () {
    $warnings = logWarnings();
    $answer = fullAnswer();
    $answer['eligibility']['reason'] = ['not', 'text']; // nested: only the reason goes
    $answer['salary'] = 'a lot';
    $answer['requirements'][] = ['text' => 'Vue', 'importance' => ['must']]; // kept, as important
    $answer['requirements'][] = 'TypeScript'; // not a requirement at all: left out, the others stay

    $verdict = Verdict::fromAnswer($answer, 'Claude Code: assessment 7');

    expect($verdict->eligibility())->toBe(Eligibility::Eligible)
        ->and($verdict->eligibility->reason)->toBeNull()
        ->and($verdict->eligibility->quote)->toBe('B2B welcome')
        ->and($verdict->salary->min)->toBeNull()
        ->and(array_map(fn ($r) => [$r->text, $r->importance], $verdict->requirements))
        ->toBe([['Laravel', 'must'], ['Vue', 'important']])
        ->and($verdict->companyName)->toBe('Acme')
        ->and(implode("\n", $warnings->getArrayCopy()))
        ->toContain('Claude Code: assessment 7: requirement 1: importance ignored')
        ->toContain('Claude Code: assessment 7: requirement 2 left out')
        ->toContain('eligibility.reason')
        ->toContain('salary');
});

it('reads an eligibility verdict Claude made up as unclear, keeping its reason', function () {
    $answer = fullAnswer();
    $answer['eligibility']['verdict'] = 'maybe';

    $verdict = readVerdict($answer);

    expect($verdict->eligibility())->toBe(Eligibility::Unclear)
        ->and($verdict->eligibility->reason)->toBe('Hires contractors in Europe.');
});

it('reads an answer that is not an object at all as unclear, with nothing else', function () {
    $warnings = logWarnings();

    $verdict = Verdict::fromAnswer('I cannot assess this', 'Claude: assessment 3');

    expect($verdict->eligibility())->toBe(Eligibility::Unclear)
        ->and($verdict->requirements)->toBe([])
        ->and($warnings->getArrayCopy())->toBe(['Claude: assessment 3: not an object, read as unclear']);
});

it('reads a verdict stored in an older shape with today\'s defaults', function () {
    $job = JobPosting::create(['source' => 'manual', 'title' => 'Dev', 'description' => 'PHP']);
    $old = JobAssessment::create([
        'job_posting_id' => $job->id, 'model' => 'claude-opus-5-5', 'status' => AssessmentStatus::Done,
        'eligibility' => Eligibility::Likely,
        'data' => [
            'eligibility' => ['verdict' => 'likely', 'reason' => 'EU contractors'],
            'stack' => ['matched' => ['PHP'], 'missing' => []], // a key from an old schema
            'location' => ['skip' => null, 'reason' => null, 'distance_km' => null, 'timezone_mismatch' => true],
        ],
    ]);

    $verdict = $old->verdict();

    expect($verdict?->eligibility())->toBe(Eligibility::Likely)
        ->and($verdict?->eligibility->quote)->toBeNull()
        ->and($verdict?->remotePolicy->type)->toBe('unknown')
        ->and($verdict?->requirements)->toBe([])
        ->and($old->locationResult()?->timezoneMismatch)->toBeTrue()
        ->and($old->locationResult()?->priority)->toBeFalse();
});
