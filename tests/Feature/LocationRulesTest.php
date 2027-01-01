<?php

declare(strict_types=1);

use App\Assessment\AssessmentRecorder;
use App\Assessment\Assessments;
use App\Assessment\PromptBuilder;
use App\Discovery\Countries;
use App\Discovery\LocationRule;
use App\Enums\SkipReason;
use App\Location\Cities;
use App\Location\LocationCheck;
use App\Location\LocationRules;
use App\Location\Regions;
use App\Models\JobPosting;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

function belgradeProfile(array $overrides = []): Profile
{
    $profile = Profile::current();
    $profile->update(array_replace([
        'residence_country' => 'RS', 'timezone' => 'Europe/Belgrade', 'cv_text' => 'CV',
        'location_rules' => workModes(['remote', 'hybrid', 'onsite']), 'relocation_countries' => [],
        'places' => [[...Cities::find('Belgrade', 'RS'), 'radius_km' => 30]],
    ], $overrides));

    return $profile->fresh();
}

/** The location rule's result for an answer, as the stored array; the fit comes from the answer's fit.score. */
function located(Profile $profile, array $answer, ?JobPosting $job = null): array
{
    return LocationCheck::evaluate($profile, readVerdict($answer), $answer['fit']['score'] ?? 0, $job)->toArray();
}

function placed(string $mode, ?string $city, ?string $country, array $extra = []): array
{
    return [
        'eligibility' => ['verdict' => 'eligible', 'reason' => 'ok', 'quote' => null],
        'remote_policy' => ['type' => $mode, 'allowed_regions' => []],
        'work_location' => ['city' => $city, 'country' => $country],
        'fit' => ['score' => 80],
        ...$extra,
    ];
}

it('finds cities by any spelling and measures distances', function () {
    expect(Cities::find('Niš')['country'])->toBe('RS')
        ->and(Cities::find('Beograd')['name'])->toBe('Belgrade')
        ->and(Cities::find('München')['name'])->toBe('Munich')
        ->and(Cities::find('Paris')['country'])->toBe('FR')
        ->and(Cities::find('Xyzzyville'))->toBeNull();

    $belgrade = Cities::find('Belgrade');
    $kragujevac = Cities::find('Kragujevac', 'RS');
    expect(Cities::distanceKm($belgrade['lat'], $belgrade['lng'], $kragujevac['lat'], $kragujevac['lng']))->toBeBetween(90, 110); // about 95 km as the crow flies
});

it('expands region groups', function () {
    expect(Regions::expand(['eu']))->toHaveCount(27)->toContain('RO')
        ->and(Regions::expand(['EEA', 'NO', 'CH']))->toContain('NO', 'CH')->toHaveCount(31)
        ->and(Regions::isGroup('Europe'))->toBeTrue();
});

it('keeps hybrid and on-site jobs within the commute radius only', function () {
    $p = belgradeProfile();

    expect(located($p, placed('hybrid', 'Belgrade', 'RS')))->toMatchArray(['skip' => null, 'distance_km' => 0])
        ->and(located($p, placed('onsite', 'Novi Sad', 'RS')))->toMatchArray(['skip' => 'distance'])
        ->and(located($p, placed('hybrid', 'Bucharest', 'RO'))['reason'])
        ->toContain('km from Belgrade (your commute is 30 km): you take no hybrid jobs anywhere else')
        ->and(located($p, placed('hybrid', null, 'DE'))['skip'])->toBe('distance') // abroad, city unknown
        ->and(located($p, placed('hybrid', null, null))['skip'])->toBeNull() // not said: Claude decides
        ->and(located($p, placed('remote_regions', null, null))['skip'])->toBeNull();

    $wider = belgradeProfile(['places' => [[...Cities::find('Belgrade', 'RS'), 'radius_km' => 150]]]);
    expect(located($wider, placed('onsite', 'Novi Sad', 'RS'))['skip'])->toBeNull();
});

it('allows hybrid in a relocation country, and skips modes the owner does not want', function () {
    $relocates = belgradeProfile(['relocation_countries' => ['RO']]);
    $remoteOnly = belgradeProfile(['location_rules' => workModes(['remote'])]);

    expect(located($relocates, placed('hybrid', 'Bucharest', 'RO'))['skip'])->toBeNull()
        ->and(located($remoteOnly, placed('hybrid', 'Belgrade', 'RS'))['skip'])->toBe('work_mode');
});

it('ranks jobs outside the timezone window last, and skips the weaker ones', function () {
    $p = belgradeProfile(['tz_window_center' => 'UTC', 'tz_window_hours' => 3]); // UTC-3 to UTC+3
    $us = ['timezone_requirement' => ['utc_from' => -8, 'utc_to' => -5, 'quote' => 'PST hours']];

    $east = ['timezone_requirement' => ['utc_from' => -4, 'utc_to' => -2, 'quote' => null]];
    $noWindow = belgradeProfile(['tz_window_hours' => null]);
    $remote = fn (array $extra = []) => placed('remote_worldwide', null, null, $extra);

    expect(located($p, $remote($us)))->toMatchArray(['timezone_mismatch' => true, 'skip' => null])
        ->and(located($p, $remote([...$us, 'fit' => ['score' => 50]]))['skip'])->toBe('timezone')
        ->and(located($p, $remote($east))['timezone_mismatch'])->toBeFalse()
        ->and(located($noWindow, $remote($us))['timezone_mismatch'])->toBeFalse(); // no window set
});

it('marks jobs tied to a priority country', function () {
    $p = belgradeProfile(['priority_countries' => ['RO', 'NL']]);

    $regions = placed('remote_regions', null, null);
    $romania = new JobPosting(['allowed_countries' => ['Romania']]);
    $fourCountries = new JobPosting(['allowed_countries' => ['Romania', 'France', 'Spain', 'Italy']]);

    expect(located($p, placed('remote_regions', null, null, ['company_country' => 'nl']))['priority'])->toBeTrue()
        ->and(located($p, $regions, $romania)['priority'])->toBeTrue()
        ->and(located($p, $regions, $fourCountries)['priority'])->toBeFalse();
});

it('skips a checked job by distance, and brings it back when the radius grows', function () {
    Queue::fake();
    belgradeProfile();
    $job = JobPosting::create(['source' => 'manual', 'title' => 'Dev', 'description' => 'x']);
    app(AssessmentRecorder::class)->record(Assessments::queue($job), readVerdict(placed('onsite', 'Novi Sad', 'RS')));

    expect($job->fresh()->skip_reason)->toBe(SkipReason::Distance);

    Profile::current()->update(['places' => [[...Cities::find('Belgrade', 'RS'), 'radius_km' => 150]]]);
    expect(app(LocationRule::class)->apply())->toBe(['skipped' => 0, 'restored' => 1])
        ->and($job->fresh()->skip_reason)->toBeNull()
        ->and($job->latestAssessment()->first()->data['location']['distance_km'])->toBeGreaterThan(30);
});

it('judges a job by its last verdict while a newer check is still queued', function () {
    Queue::fake();
    belgradeProfile();
    $job = JobPosting::create(['source' => 'manual', 'title' => 'Dev', 'description' => 'x']);
    app(AssessmentRecorder::class)->record(Assessments::queue($job), readVerdict(placed('onsite', 'Novi Sad', 'RS')));
    Assessments::queue($job); // a re-check, not done yet

    Profile::current()->update(['places' => [[...Cities::find('Belgrade', 'RS'), 'radius_km' => 150]]]);

    expect(app(LocationRule::class)->apply()['restored'])->toBe(1)
        ->and($job->fresh()->skip_reason)->toBeNull();
});

it('lets remote jobs limited to a target region through to the check', function () {
    $p = belgradeProfile();
    expect(Countries::allows(['Germany'], $p->remoteCountries()))->toBeFalse();

    $p->update(['target_regions' => ['EU']]);
    expect(Countries::allows(['Germany'], $p->fresh()->remoteCountries()))->toBeTrue();
});

it('puts jobs outside the working hours last on the board, and priority ones higher', function () {
    $this->actingAs(User::factory()->create());
    $make = function (string $title, int $fit, array $location) {
        JobPosting::create(['description' => 'x', 'title' => $title])->assessments()->create([
            'model' => 'm', 'status' => 'done', 'eligibility' => 'eligible', 'fit_score' => $fit,
            'data' => ['location' => [...['skip' => null, 'reason' => null, 'distance_km' => null, 'timezone_mismatch' => false, 'priority' => false], ...$location]],
        ]);
    };
    $make('late hours', 95, ['timezone_mismatch' => true]);
    $make('plain', 80, []);
    $make('priority', 75, ['priority' => true]);

    $this->get('/board')->assertInertia(fn (Assert $page) => $page
        ->where('lanes.inbox.0.title', 'priority')
        ->where('lanes.inbox.1.title', 'plain')
        ->where('lanes.inbox.2.title', 'late hours')
        ->where('lanes.inbox.2.outside_hours', true));
});

it('tells Claude about the commute area, target regions and hours window', function () {
    $p = belgradeProfile(['target_regions' => ['EU'], 'priority_countries' => ['RO'], 'tz_window_center' => 'UTC', 'tz_window_hours' => 3]);

    expect((new PromptBuilder)->system($p))
        ->toContain('Commute area for on-site/hybrid: within 30 km of Belgrade, RS')
        ->toContain('Target regions for remote jobs: EU; ranked first: RO')
        ->toContain('Working hours window: UTC-3 to UTC+3');
});

it('takes hybrid or on-site work past the commute only where the table ticks it', function () {
    $country = belgradeProfile(['location_rules' => [...workModes(['hybrid']), 'country' => ['remote', 'hybrid']]]);
    $moving = belgradeProfile(['relocation_countries' => ['RO'], 'location_rules' => workModes([])]);

    expect(located($country, placed('hybrid', 'Novi Sad', 'RS'))['skip'])->toBeNull()
        ->and(located($country, placed('onsite', 'Novi Sad', 'RS'))['skip'])->toBe('work_mode') // on-site nowhere
        ->and(located($moving, placed('hybrid', 'Bucharest', 'RO'))['skip'])->toBe('work_mode')
        ->and(located(belgradeProfile(['relocation_countries' => ['RO'], 'location_rules' => [
            ...workModes(['onsite']), 'near' => ['remote'],
        ]]), placed('onsite', 'Bucharest', 'RO'))['skip'])->toBeNull();
});

it('names the row that skipped a job', function () {
    $p = belgradeProfile(['location_rules' => workModes(['hybrid'])]);

    expect(located($p, placed('hybrid', 'Novi Sad', 'RS'))['reason'])->toBe(
        'Hybrid in Novi Sad, Serbia, 70 km from Belgrade (your commute is 30 km): you take no hybrid jobs elsewhere in '
        .'Serbia.'
    );
});

it('takes remote jobs limited to other countries only with "anywhere else" ticked', function () {
    $p = belgradeProfile(['target_regions' => ['EU'], 'location_rules' => workModes([])]);
    $anywhere = belgradeProfile(['location_rules' => [...workModes([]), 'world' => ['remote']]]);
    $noRegion = belgradeProfile(['target_regions' => ['EU'], 'location_rules' => [...workModes([]), 'region' => []]]);

    expect($p->takesRemoteFrom(['Serbia']))->toBeTrue()
        ->and($p->takesRemoteFrom(['Romania']))->toBeTrue() // in the EU target region
        ->and($p->takesRemoteFrom(['United States']))->toBeFalse()
        ->and($anywhere->takesRemoteFrom(['United States']))->toBeTrue()
        ->and($noRegion->takesRemoteFrom(['Romania']))->toBeFalse();
});

it('keeps only the modes a row can have, and fills missing rows with the defaults', function () {
    $sent = ['near' => ['onsite', 'remote'], 'world' => ['hybrid', 'remote'], 'x' => ['remote']];

    expect(LocationRules::normalize($sent))->toBe(['near' => ['remote', 'onsite'], 'country' => [], 'relocate' => [],
        'region' => [], 'world' => ['remote']])
        ->and(LocationRules::of(belgradeProfile(['location_rules' => null]))->rows())->toBe(LocationRules::DEFAULT);
});

it('says the table in plain words', function () {
    $p = belgradeProfile(['location_rules' => workModes(['hybrid', 'onsite'])]);

    expect(LocationRules::of($p)->describe($p))->toBe([
        'Remote, hybrid or on-site jobs within 30 km of Belgrade.',
        'Remote jobs elsewhere in Serbia.',
        'Remote jobs in countries you would move to.', // none set: no office there to go to
        'Remote jobs in your target regions.',
        'No jobs anywhere else.',
    ]);
});

it('fills the table from the old work modes so nothing changes', function () {
    $migration = require database_path('migrations/2027_01_04_000000_replace_work_modes_with_location_rules.php');
    Profile::current();
    $migration->down();
    DB::table('profiles')->update(['work_modes' => json_encode(['remote', 'hybrid'])]);

    $migration->up();

    expect(Profile::current()->location_rules)->toBe(workModes(['remote', 'hybrid']));
});
