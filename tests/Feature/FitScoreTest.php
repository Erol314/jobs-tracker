<?php

declare(strict_types=1);

use App\Assessment\AssessmentRecorder;
use App\Assessment\Assessments;
use App\Assessment\FitScore;
use App\Assessment\Verdict\Requirement;
use App\Models\JobPosting;
use Illuminate\Support\Facades\Queue;

/** The fit for an answer, as the stored array. */
function fit(array $answer): array
{
    return FitScore::compute(readVerdict($answer))->toArray();
}

function req(string $importance, string $match, string $text = 'PHP'): array
{
    return ['text' => $text, 'importance' => $importance, 'category' => 'skill', 'match' => $match, 'evidence' => null];
}

it('weights requirements by importance and match', function () {
    // must strong 3, important partial 1, nice none 0: 4 of 6
    $fit = fit(['requirements' => [req('must', 'strong'), req('important', 'partial'), req('nice', 'none')]]);

    expect($fit)->toMatchArray(['score' => 67, 'source' => 'requirements', 'base' => 67, 'missing_must' => 0, 'cap' => null]);
});

it('adds shared domains and takes off red flags', function () {
    $fit = fit([
        'requirements' => [req('must', 'strong'), req('important', 'partial')], // 4 of 5 = 80
        'domain_overlap' => ['SaaS', 'invoicing', 'OCR'], // +10 (max)
        'red_flags' => ['agency'], // -5
    ]);

    expect($fit)->toMatchArray(['score' => 85, 'domain_bonus' => 10, 'red_flag_penalty' => 5]);
});

it('caps the score for each must-have the CV does not show', function () {
    $nice = array_fill(0, 20, req('nice', 'strong'));

    expect(fit(['requirements' => [req('must', 'none'), ...$nice]])['score'])->toBe(60)
        ->and(fit(['requirements' => [req('must', 'none'), req('must', 'none'), ...$nice]])['score'])->toBe(45)
        ->and(fit(['requirements' => array_fill(0, 4, req('must', 'none'))])['score'])->toBe(0);
});

it('falls back to Claude\'s estimate when the posting lists no requirements', function () {
    expect(fit(['requirements' => [], 'fit_score' => 72]))->toMatchArray(['score' => 72, 'source' => 'claude'])
        ->and(fit(['fit_score' => 300])['score'])->toBe(100);
});

it('cleans requirements: unknown values become important / none, empty ones go', function () {
    $requirements = readVerdict(['requirements' => [
        ['text' => ' Laravel ', 'importance' => 'critical', 'category' => 'x', 'match' => 'yes', 'evidence' => ''],
        ['text' => ''],
        'junk',
    ]])->requirements;

    expect(array_map(fn (Requirement $r) => $r->toArray(), $requirements))->toBe([
        [
            'text' => 'Laravel', 'importance' => 'important', 'category' => 'other', 'match' => 'none',
            'evidence' => null,
        ],
    ]);
});

it('stores the computed score, not Claude\'s, on the assessment', function () {
    Queue::fake();
    $job = JobPosting::create(['source' => 'manual', 'title' => 'Dev', 'description' => 'PHP']);
    $a = Assessments::queue($job);

    app(AssessmentRecorder::class)->record($a, readVerdict([
        'eligibility' => ['verdict' => 'eligible', 'reason' => 'ok', 'quote' => null],
        'requirements' => [req('must', 'strong'), req('nice', 'none')], // 3 of 4
        'fit_score' => 20,
    ]));

    expect($a->fresh()->fit_score)->toBe(75)
        ->and($a->fresh()->data['fit']['source'])->toBe('requirements')
        ->and($a->fresh()->data['requirements'][0]['text'])->toBe('PHP');
});
