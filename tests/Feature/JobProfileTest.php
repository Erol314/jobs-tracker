<?php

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
        'work_modes' => ['remote', 'hybrid'],
        'onsite_cities' => 'Belgrade',
        'languages' => 'English C1, Romanian native, Russian native',
        'target_roles' => 'Senior PHP / Laravel developer',
        'must_have_keywords' => 'php, laravel',
        'must_not_keywords' => 'wordpress',
        'min_salary' => 3000,
        'salary_currency' => 'eur',
        'seniority' => 'senior',
        'dealbreakers' => 'No gambling',
    ], $overrides);
}

it('redirects guests', function () {
    $this->get('/job-profile')->assertRedirect('/login');
    $this->put('/job-profile', validProfile())->assertRedirect('/login');
});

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
        ->and($p->languages)->toBe(['English C1', 'Romanian native', 'Russian native'])
        ->and($p->salary_currency)->toBe('EUR')
        ->and($p->needs_visa_sponsorship)->toBeTrue()
        ->and($p->isComplete())->toBeTrue();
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
        ->put('/job-profile', validProfile(['work_modes' => ['moon']]))
        ->assertSessionHasErrors('work_modes.0');
});
