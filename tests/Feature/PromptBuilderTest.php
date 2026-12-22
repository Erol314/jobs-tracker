<?php

use App\Assessment\PromptBuilder;
use App\Cv\CvExtraction;
use App\Models\CvVersion;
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

it('adds what was read out of the CV, and the requirement rules', function () {
    $cv = CvExtraction::save(CvVersion::create(['number' => 1, 'label' => 'EN', 'text' => 'CV']), [
        'years_experience' => 7,
        'skills' => [['name' => 'Laravel', 'category' => 'backend', 'level' => 'core', 'years' => 6, 'evidence' => null]],
        'domains' => [['name' => 'multi-tenant B2B SaaS', 'evidence' => 'document management']],
        'remote_work' => 'Worked from Serbia for a French company',
    ]);
    $profile = Profile::current();
    $profile->update(['active_cv_version_id' => $cv->id, 'cv_text' => 'CV']);

    expect((new PromptBuilder)->system($profile->fresh()))
        ->toContain('Skills (level, years): Laravel (core, 6 yr)')
        ->toContain('Domains: multi-tenant B2B SaaS (document management)')
        ->toContain('Remote work: Worked from Serbia')
        ->toContain('requirements: every requirement the posting states');
});
