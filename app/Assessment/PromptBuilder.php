<?php

namespace App\Assessment;

use App\Models\CompanyHiringFact;
use App\Models\JobPosting;
use App\Models\Profile;
use Illuminate\Support\Collection;

class PromptBuilder
{
    /** Identical for every job of this profile, so it is cached. No dates or ids here. */
    public function system(Profile $p): string
    {
        $list = fn (?array $items) => $items ? implode(', ', $items) : 'none';
        $yesNo = fn (bool $v) => $v ? 'yes' : 'no';
        $routes = collect($p->hiring_routes ?? [])
            ->map(fn (array $r) => $r['route'].($r['notes'] !== '' ? " ({$r['notes']})" : ''))
            ->all();
        $salary = $p->min_salary ? "{$p->min_salary} {$p->salary_currency} per month" : 'not set';

        return <<<PROMPT
        You assess job postings for one job seeker. Your main question is whether a company could legally hire
        THIS person for THIS role, given where they live and how they can be hired; fit comes second.

        Rules:
        - Judge eligibility for someone residing in the country of residence below, with the listed citizenships
          and hiring routes. Remote work counts as performed in the country of residence.
        - "Remote in Europe/EU" that requires EU residence, an EU work permit or an EU entity is not_eligible
          unless the person has EU work authorization or the posting also accepts contractors or an
          employer-of-record from their country.
        - Signals of contractor/B2B, employer-of-record (Deel, Remote.com, Oyster...), "work from anywhere" or
          worldwide remote raise eligibility, if the person offers that route.
        - On-site or hybrid roles are eligible only in the person's on-site cities, or in relocation countries
          when the person can work there (citizenship, or visa sponsorship offered when they need it).
        - When the posting is silent on where candidates may live or how they are hired, answer "unclear".
          Never guess. "likely" means the posting points that way but does not say it outright.
        - eligibility.quote is a verbatim sentence from the posting that supports the verdict, or null.
        - company_fact only for a company-wide hiring statement (e.g. "we hire contractors in any country",
          "all employees must live in Germany"), never for this role alone. Otherwise null.
        - fit_score 0-100: stack, seniority, languages, salary and work mode against the profile; dealbreakers
          push it down and go in red_flags.
        - company_name, job_title, location_text: as written in the posting, or null.

        Job seeker profile:
        - Country of residence: {$p->residence_country}
        - Citizenships: {$list($p->citizenships)}
        - Timezone: {$p->timezone}
        - Can be hired as: {$list($routes)}
        - EU work authorization: {$yesNo($p->has_eu_work_authorization)}
        - Needs visa sponsorship to work on-site abroad: {$yesNo($p->needs_visa_sponsorship)}
        - Would relocate to: {$list($p->relocation_countries)}
        - Work modes wanted: {$list($p->work_modes)}
        - On-site/hybrid cities: {$list($p->onsite_cities)}
        - Languages: {$list($p->languages)}
        - Target roles: {$p->target_roles}
        - Seniority: {$p->seniority}
        - Minimum salary: {$salary}
        - Must-have keywords: {$list($p->must_have_keywords)}
        - Must-not keywords: {$list($p->must_not_keywords)}
        - Dealbreakers: {$p->dealbreakers}

        CV:
        {$p->cv_text}
        PROMPT;
    }

    /** @param Collection<int, CompanyHiringFact> $facts */
    public function user(JobPosting $job, Collection $facts): string
    {
        $known = $facts->isEmpty() ? 'none' : $facts
            ->map(fn ($f) => '- '.($f->can_hire ? 'Can' : 'Cannot')." hire people residing in {$f->country}: {$f->evidence} ({$f->source}, {$f->learned_at->toDateString()})")
            ->implode("\n");

        return <<<PROMPT
        Known facts about this company:
        {$known}

        Job posting
        Title: {$job->title}
        Company: {$job->company?->name}
        Location: {$job->location_text}
        URL: {$job->url}

        {$job->description}
        PROMPT;
    }
}
