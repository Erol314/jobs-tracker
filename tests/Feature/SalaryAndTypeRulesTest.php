<?php

declare(strict_types=1);

use App\Assessment\AssessmentRecorder;
use App\Assessment\Assessments;
use App\Discovery\LocationRule;
use App\Enums\SkipReason;
use App\Models\JobPosting;
use App\Models\Profile;
use Illuminate\Support\Facades\Queue;

/** A remote job paying up to $max in $currency per $period. */
function paying(?int $max, ?string $currency = 'EUR', ?string $period = 'year', ?int $min = null): array
{
    return placed('remote_worldwide', null, null,
        ['salary' => ['min' => $min, 'max' => $max, 'currency' => $currency, 'period' => $period]]);
}

function typed(?string $type): array
{
    return placed('remote_worldwide', null, null, ['employment_type' => $type]);
}

/** An owner who wants at least 3,000 EUR a month. */
function earner(array $overrides = []): Profile
{
    return belgradeProfile(['min_salary' => 3000, 'salary_currency' => 'EUR', ...$overrides]);
}

it('skips a job whose stated top pay is below the monthly minimum, a year counting as 12 months', function () {
    $p = earner();

    expect(located($p, paying(30000)))->toMatchArray([
        'skip' => 'salary',
        'reason' => 'Pays at most 2,500 EUR a month (30,000 EUR a year): your minimum is 3,000 EUR.',
    ])
        ->and(located($p, paying(2900, period: 'month'))['reason'])
        ->toBe('Pays at most 2,900 EUR a month: your minimum is 3,000 EUR.')
        ->and(located($p, paying(36000))['skip'])->toBeNull()
        ->and(located($p, paying(3000, 'eur', 'month'))['skip'])->toBeNull();
});

it('decides nothing on pay it cannot compare', function (array $answer, array $profile) {
    expect(located(earner($profile), $answer)['skip'])->toBeNull();
})->with([
    'no top of the range' => [paying(null, min: 20000), []],
    'another currency' => [paying(20000, 'USD'), []],
    'by the hour' => [paying(20, period: 'hour'), []],
    'no period' => [paying(20000, period: null), []],
    'no currency on the profile' => [paying(20000), ['salary_currency' => null]],
    'no minimum' => [paying(20000), ['min_salary' => null]],
]);

it('skips a stated employment type the owner does not take', function () {
    $p = earner();

    expect(located($p, typed('part_time')))->toMatchArray([
        'skip' => 'employment_type', 'reason' => 'Part-time: not a kind of job you take.',
    ])
        ->and(located($p, typed('internship'))['skip'])->toBe('employment_type')
        ->and(located($p, typed('full_time'))['skip'])->toBeNull()
        ->and(located($p, typed('freelance_project'))['skip'])->toBeNull()
        ->and(located($p, typed(null))['skip'])->toBeNull();

    $p->update(['employment_types' => ['full_time', 'part_time']]);
    expect(located($p->fresh(), typed('part_time'))['skip'])->toBeNull()
        ->and(located($p->fresh(), typed('fixed_term'))['skip'])->toBe('employment_type');
});

it('gives a new profile the default employment types', function () {
    expect(Profile::current()->employmentTypes())->toBe(['full_time', 'fixed_term', 'freelance_project']);
});

it('keeps the first rule\'s reason when several apply', function () {
    $answer = [...paying(12000), 'employment_type' => 'part_time', 'languages_required' => [
        ['language' => 'Dutch', 'level' => null, 'required' => true],
    ]];

    expect(located(earner(), $answer)['skip'])->toBe('language')
        ->and(located(earner(), [...paying(12000), 'employment_type' => 'part_time'])['skip'])->toBe('salary');
});

it('brings a skipped job back when the owner lowers the minimum', function () {
    Queue::fake();
    earner();
    $job = JobPosting::create(['source' => 'manual', 'title' => 'Dev', 'description' => 'x']);
    app(AssessmentRecorder::class)->record(Assessments::queue($job), readVerdict(paying(30000)));
    expect($job->fresh()->skip_reason)->toBe(SkipReason::Salary);

    Profile::current()->update(['min_salary' => 2500]);
    expect(app(LocationRule::class)->apply()['restored'])->toBe(1);
});
