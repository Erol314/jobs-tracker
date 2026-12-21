<?php

use App\Assessment\PromptBuilder;
use App\Models\Profile;

it('builds a deterministic system prompt with the profile', function () {
    $profile = new Profile([
        'citizenships' => ['RS'], 'residence_country' => 'RS', 'timezone' => 'Europe/Belgrade',
        'hiring_routes' => [['route' => 'contractor', 'notes' => 'via own company']], 'has_eu_work_authorization' => false,
        'needs_visa_sponsorship' => true, 'relocation_countries' => [], 'work_modes' => ['remote'],
        'onsite_cities' => ['Belgrade'], 'languages' => ['English C1'], 'cv_text' => 'Laravel and Vue for 8 years',
        'target_roles' => 'Senior PHP', 'must_have_keywords' => ['php'], 'must_not_keywords' => [],
        'min_salary' => 3000, 'salary_currency' => 'EUR', 'seniority' => 'senior', 'dealbreakers' => 'No gambling',
    ]);

    $a = (new PromptBuilder)->system($profile);

    expect($a)->toBe((new PromptBuilder)->system($profile))
        ->toContain('Country of residence: RS')
        ->toContain('contractor (via own company)')
        ->toContain('EU work authorization: no')
        ->toContain('Laravel and Vue for 8 years')
        ->toContain('No gambling');
});
