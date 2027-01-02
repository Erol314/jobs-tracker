<?php

declare(strict_types=1);

use App\Assessment\PromptBuilder;
use App\Cv\CvExtraction;
use App\Models\CvVersion;
use App\Models\Profile;

it('builds a deterministic system prompt with the profile', function () {
    $profile = new Profile([
        'citizenships' => ['RS'], 'residence_country' => 'RS', 'timezone' => 'Europe/Belgrade',
        'hiring_routes' => [['route' => 'contractor', 'notes' => 'via own company']], 'has_eu_work_authorization' => false,
        'needs_visa_sponsorship' => true, 'relocation_countries' => [], 'location_rules' => workModes(['remote']),
        'languages' => [['language' => 'English', 'level' => 'C1']], 'cv_text' => 'Laravel and Vue for 8 years',
        'target_roles' => 'Senior PHP', 'must_have_keywords' => ['php'], 'must_not_keywords' => [],
        'min_salary' => 3000, 'salary_currency' => 'EUR', 'seniority' => 'senior', 'dealbreakers' => 'No gambling',
    ]);

    $a = (new PromptBuilder)->system($profile);

    expect($a)->toBe((new PromptBuilder)->system($profile))
        ->toContain('Country of residence: RS')
        ->toContain('contractor (via own company)')
        ->toContain('EU work authorization: no')
        ->toContain('Languages: English C1')
        ->toContain('Laravel and Vue for 8 years')
        ->toContain('No gambling')
        ->toContain('A required security clearance')
        ->not->toContain('a much lower salary');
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

it('says "not set" for a profile field the owner left empty, instead of an empty line', function () {
    $profile = new Profile([
        'min_salary' => 3000, 'has_eu_work_authorization' => false, 'needs_visa_sponsorship' => false,
    ]);

    expect((new PromptBuilder)->system($profile))
        ->toContain('Country of residence: not set')
        ->toContain('Timezone: not set')
        ->toContain('Seniority: not set')
        ->toContain('Dealbreakers: not set')
        ->toContain('Minimum salary: 3000 per month')
        ->toContain("CV:\n(no CV given)");
});
