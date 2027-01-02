<?php

declare(strict_types=1);

use App\Demo\DemoAnswers;
use App\Enums\AiAction;

const DEMO_CV = "Demo Developer - Senior PHP Developer\nBelgrade, Serbia\n9 years with PHP, Laravel and Vue 3, MySQL."
    ."\nLanguages: Serbian (native), English (C1)";

it('reads where the posting lets you work', function (string $posting, string $verdict, string $remote) {
    $answer = DemoAnswers::for(AiAction::Check, $posting, null, DEMO_CV);

    expect($answer['eligibility']['verdict'])->toBe($verdict)
        ->and($answer['remote_policy']['type'])->toBe($remote)
        ->and($answer['eligibility']['reason'])->toStartWith(DemoAnswers::NOTE);
})->with([
    'anywhere' => ['Fully remote, work from anywhere.', 'eligible', 'remote_worldwide'],
    'Europe' => ['Remote within the EU.', 'eligible', 'remote_regions'],
    'US only' => ['Remote, US-only. PHP.', 'not_eligible', 'remote_regions'],
    'hybrid' => ['Hybrid, three days in Berlin.', 'unclear', 'hybrid'],
    'nothing said' => ['We build payments software.', 'likely', 'unknown'],
]);

it('quotes the line that decided, and matches what the posting asks against the CV', function () {
    $posting = "Senior Laravel Developer\nRemote (Europe)\nYou know PHP, Laravel and Kubernetes. Go is a plus.";

    $answer = DemoAnswers::for(AiAction::Recheck, $posting, null, DEMO_CV);

    expect($answer['eligibility']['quote'])->toBe('Remote (Europe)')
        ->and($answer['seniority'])->toBe('senior')
        ->and(array_column($answer['requirements'], 'match', 'text'))
        ->toBe(['PHP' => 'strong', 'Laravel' => 'strong', 'Go' => 'none', 'Kubernetes' => 'none'])
        ->and($answer['requirements'][0]['importance'])->toBe('must')
        ->and($answer['requirements'][0]['evidence'])->toBe('Demo Developer - Senior PHP Developer');
});

it('reads the languages, pay, kind of job and people management the posting names', function () {
    $posting = "Part-time Team Lead, manage a team of four.\nGerman is required.\nSalary: €60,000 - €80,000 a year.";

    $answer = DemoAnswers::for(AiAction::Check, $posting, null, DEMO_CV);

    expect($answer['languages_required'])->toBe([
        ['language' => 'English', 'level' => 'C1', 'required' => true],
        ['language' => 'German', 'level' => 'B2', 'required' => true],
    ])
        ->and($answer['salary'])->toBe(['min' => 60000, 'max' => 80000, 'currency' => 'EUR', 'period' => 'year'])
        ->and($answer['employment_type'])->toBe('part_time')
        ->and($answer['manages_people'])->toBeTrue();
});

it('leaves pay and the kind of job empty when the posting says nothing', function () {
    $answer = DemoAnswers::for(AiAction::Check, 'PHP developer, remote.', null, DEMO_CV);

    expect($answer['salary']['min'])->toBeNull()
        ->and($answer['employment_type'])->toBeNull()
        ->and($answer['manages_people'])->toBeFalse();
});

it('does not take plain English words for technologies', function () {
    $answer = DemoAnswers::for(AiAction::Check, 'Please go to the rest of the page. Javascript welcome.', null, '');

    expect(array_column($answer['requirements'], 'text'))->toBe(['JavaScript']);
});

it('reads a CV', function () {
    $cv = DemoAnswers::for(AiAction::CvRead, DEMO_CV, null, '');

    expect($cv['residence'])->toBe(['city' => 'Belgrade', 'country' => 'Serbia'])
        ->and($cv['years_experience'])->toBe(9)
        ->and($cv['seniority'])->toBe('senior')
        ->and($cv['languages'])->toBe([
            ['language' => 'Serbian', 'level' => 'native'], ['language' => 'English', 'level' => 'C1'],
        ])
        ->and(array_column($cv['skills'], 'name'))->toBe(['PHP', 'Laravel', 'Vue', 'MySQL']);
});

it('sorts an email by its words', function (string $email, string $category) {
    expect(DemoAnswers::for(AiAction::Reply, $email, null, '')['category'])->toBe($category);
})->with([
    ['Unfortunately we decided to move forward with other candidates.', 'rejection'],
    ['Could we schedule a call next week?', 'interview'],
    ['Thank you for applying!', 'acknowledgement'],
    ['Our December newsletter', 'other'],
]);

it('writes a letter only from what the CV shows, and names the gaps', function () {
    $letter = DemoAnswers::for(AiAction::CoverLetter, 'We need PHP and Kubernetes.', null, DEMO_CV);

    expect($letter['letter'])->toContain('PHP')->toContain(DemoAnswers::NOTE)
        ->and($letter['claims'])->toBe([['sentence' => 'I have used PHP.',
            'cv_evidence' => 'Demo Developer - Senior PHP Developer']])
        ->and($letter['gaps'])->toBe(['Kubernetes']);
});
