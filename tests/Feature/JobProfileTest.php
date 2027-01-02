<?php

declare(strict_types=1);

use App\Location\LocationRules;
use App\Models\Profile;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function validProfile(array $overrides = []): array
{
    return array_merge([
        'citizenships' => 'rs',
        'residence_country' => 'RS',
        'timezone' => 'Europe/Belgrade',
        'hiring_routes' => [['route' => 'contractor', 'notes' => 'via own company']],
        'has_eu_work_authorization' => false,
        'needs_visa_sponsorship' => true,
        'relocation_countries' => '',
        'location_rules' => workModes(['remote', 'hybrid']),
        'home_city' => 'Belgrade',
        'commute_radius_km' => 25,
        'target_regions' => 'eu, ch',
        'priority_countries' => 'ro, nl',
        'tz_window_center' => 'Europe/Paris',
        'tz_window_hours' => 3,
        'languages' => [['language' => 'English', 'level' => 'C1'], ['language' => 'Romanian', 'level' => 'native'],
            ['language' => '', 'level' => null]],
        'target_roles' => 'Senior PHP / Laravel developer',
        'must_have_keywords' => 'php, laravel',
        'must_not_keywords' => 'wordpress',
        'min_salary' => 3000,
        'salary_currency' => 'eur',
        'seniority' => 'senior',
        'dealbreakers' => 'No gambling',
        'cover_letter_sample' => 'Hello, I am Mara.',
    ], $overrides);
}

it('shows the profile page', function () {
    $this->actingAs(User::factory()->create())->get('/job-profile')
        ->assertInertia(fn (Assert $page) => $page->component('JobProfile/Edit')->has('profile')->has('routes', 3));
});

it('saves the profile', function () {
    Profile::current()->update(['cv_text' => 'Senior PHP developer']); // managed on the CV page, left alone here
    $this->actingAs(User::factory()->create())->put('/job-profile', validProfile())
        ->assertRedirect('/job-profile')->assertSessionHasNoErrors();

    $p = Profile::current();
    expect($p->citizenships)->toBe(['RS'])
        ->and($p->residence_country)->toBe('RS')
        ->and($p->hiring_routes)->toBe([['route' => 'contractor', 'notes' => 'via own company']])
        ->and($p->must_have_keywords)->toBe(['php', 'laravel'])
        ->and($p->relocation_countries)->toBe([])
        ->and($p->languages)->toBe([['language' => 'English', 'level' => 'C1'],
            ['language' => 'Romanian', 'level' => 'native']])
        ->and($p->salary_currency)->toBe('EUR')
        ->and($p->needs_visa_sponsorship)->toBeTrue()
        ->and($p->cover_letter_sample)->toBe('Hello, I am Mara.')
        ->and($p->homePlace())->toMatchArray(['name' => 'Belgrade', 'country' => 'RS', 'radius_km' => 25])
        ->and($p->target_regions)->toBe(['EU', 'CH'])
        ->and($p->priority_countries)->toBe(['RO', 'NL'])
        ->and($p->tz_window_hours)->toBe(3)
        ->and($p->isComplete())->toBeTrue();
});

it('saves the location table, dropping office modes where there is no office', function () {
    $this->actingAs(User::factory()->create())->put('/job-profile', validProfile(['location_rules' => [
        'near' => ['remote', 'onsite'], 'country' => ['hybrid'], 'region' => ['remote', 'onsite'],
        'world' => ['remote'],
    ]]))->assertSessionHasNoErrors();

    expect(Profile::current()->location_rules)->toBe(['near' => ['remote', 'onsite'], 'country' => ['hybrid'],
        'relocate' => [], 'region' => ['remote'], 'world' => ['remote']]);
});

it('shows every row of the location table, with defaults for a new profile', function () {
    $this->actingAs(User::factory()->create())->get('/job-profile')
        ->assertInertia(fn (Assert $page) => $page->where('profile.location_rules', LocationRules::DEFAULT));
});

it('rejects a country name instead of a code', function () {
    $this->actingAs(User::factory()->create())
        ->put('/job-profile', validProfile(['residence_country' => 'Serbia']))
        ->assertSessionHasErrors('residence_country');
});

it('rejects an unknown hiring route', function () {
    $this->actingAs(User::factory()->create())
        ->put('/job-profile', validProfile(['hiring_routes' => [['route' => 'freelance-magic', 'notes' => '']]]))
        ->assertSessionHasErrors('hiring_routes.0.route');
});

it('rejects an unknown work mode', function () {
    $this->actingAs(User::factory()->create())
        ->put('/job-profile', validProfile(['location_rules' => ['near' => ['moon']]]))
        ->assertSessionHasErrors('location_rules.near.0');
});

it('rejects a home city it cannot place, and an unknown target region', function () {
    $this->actingAs(User::factory()->create())
        ->put('/job-profile', validProfile(['home_city' => 'Xyzzyville', 'target_regions' => 'EU, MARS']))
        ->assertSessionHasErrors(['target_regions.1']);
    $this->put('/job-profile', validProfile(['home_city' => 'Xyzzyville']))->assertSessionHasErrors(['home_city']);
    $this->put('/job-profile', validProfile(['home_city' => 'Belgrade', 'residence_country' => '']))->assertSessionHasErrors(['home_city']);
});

it('rejects a language level off the ladder', function () {
    $this->actingAs(User::factory()->create())
        ->put('/job-profile', validProfile(['languages' => [['language' => 'English', 'level' => 'fluent']]]))
        ->assertSessionHasErrors(['languages.0.level']);
});

it('defaults the commute distance to 30 km and keeps further places', function () {
    Profile::current()->update(['places' => [
        ['name' => 'Old', 'country' => 'RS', 'lat' => 0, 'lng' => 0, 'radius_km' => 5],
        ['name' => 'Kragujevac', 'country' => 'RS', 'lat' => 44.02, 'lng' => 20.92, 'radius_km' => 20],
    ]]);
    $this->actingAs(User::factory()->create())
        ->put('/job-profile', validProfile(['home_city' => 'Novi Sad', 'commute_radius_km' => null]))->assertSessionHasNoErrors();

    expect(array_column(Profile::current()->places, 'name'))->toBe(['Novi Sad', 'Kragujevac'])
        ->and(Profile::current()->homePlace()['radius_km'])->toBe(30);
});

it('says in plain words what is wrong with a list, wherever in it that is', function () {
    $this->actingAs(User::factory()->create())
        ->put('/job-profile', validProfile([
            'citizenships' => 'RS, Germany', 'timezone' => 'Belgrade', 'salary_currency' => 'euro',
        ]))
        ->assertSessionHasErrors([
            'citizenships.1' => 'Use 2-letter country codes, like DE.',
            'timezone' => 'Use a timezone name like Europe/Belgrade.',
            'salary_currency' => 'Use a 3-letter currency code, like EUR.',
        ]);
});

it('keeps jobs that do not say how they hire unless the owner says to skip them', function () {
    expect(Profile::current()->ask_when_route_unsaid)->toBeTrue();

    $this->actingAs(User::factory()->create())
        ->put('/job-profile', validProfile(['ask_when_route_unsaid' => false]))->assertSessionHasNoErrors();
    expect(Profile::current()->fresh()->ask_when_route_unsaid)->toBeFalse();
});

it('saves the level as a step of the ladder, with how far the owner reaches', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->put('/job-profile', validProfile(['seniority' => 'guru']))
        ->assertSessionHasErrors('seniority');

    $this->actingAs($user)->put('/job-profile', validProfile([
        'seniority' => 'lead', 'seniority_reach_up' => 0, 'seniority_reach_down' => 2, 'takes_manager_roles' => true,
    ]))->assertSessionHasNoErrors();

    expect(Profile::current()->fresh())->seniority->toBe('lead')->seniority_reach_up->toBe(0)
        ->seniority_reach_down->toBe(2)->takes_manager_roles->toBeTrue();
});

it('saves the employment types the owner takes, and rejects unknown ones', function () {
    $this->actingAs(User::factory()->create())
        ->put('/job-profile', validProfile(['employment_types' => ['full_time', 'internship']]))
        ->assertSessionHasNoErrors();
    expect(Profile::current()->employment_types)->toBe(['full_time', 'internship']);

    $this->put('/job-profile', validProfile(['employment_types' => ['gig']]))
        ->assertSessionHasErrors(['employment_types.0']);
});
