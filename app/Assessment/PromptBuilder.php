<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Cv\CvExtraction;
use App\Location\LocationRules;
use App\Models\CompanyHiringFact;
use App\Models\JobPosting;
use App\Models\Profile;
use Illuminate\Support\Collection;

/** @phpstan-import-type CvDetails from CvExtraction */
class PromptBuilder
{
    /** Identical for every job of this profile, so it is cached. No dates or ids here. */
    public function system(Profile $p): string
    {
        $list = fn (?array $items) => ($items ?? []) !== [] ? implode(', ', $items) : 'none';
        $yesNo = fn (bool $v) => $v ? 'yes' : 'no';
        $text = fn (?string $v) => filled($v) ? $v : 'not set';
        $cv = filled($p->cv_text) ? $p->cv_text : '(no CV given)';
        $routes = collect($p->hiring_routes ?? [])
            ->map(fn (array $r) => $r['route'].(($r['notes'] ?? '') !== '' ? " ({$r['notes']})" : ''))
            ->all();
        $salary = ($p->min_salary ?? 0) > 0
            ? trim($p->min_salary.' '.($p->salary_currency ?? '')).' per month'
            : 'not set';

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
        - eligibility.only_country_limit: true when the ONLY thing against the person is that the job is limited
          to countries or regions they don't live in and the posting states no hiring route (nothing about
          contractors, an employer of record or employees). False when anything else rules them out too: a
          citizenship or work permit it asks for, having to be based there already, military service, student
          status, or a stated employee-only contract. False when nothing is against them.
        - A language is never a reason for the verdict: it goes in languages_required, and the app compares it
          with the person's languages.
        - On-site or hybrid roles are eligible only within the commute area below, or in relocation countries
          when the person can work there (citizenship, or visa sponsorship offered when they need it). Everywhere
          else only remote work counts.
        - A remote job limited to a target region the person does not live in is eligible only through a route
          the posting or a company fact supports (contractor/B2B, employer-of-record); otherwise not_eligible.
        - work_location: for hybrid or on-site roles, the city (its English name) and country code of the office;
          nulls for remote roles or when not said.
        - company_country: country code of the hiring company or its headquarters, when the posting says it.
        - timezone_requirement: the UTC offsets the working hours must fall in or overlap with, when the posting
          sets them ("US Eastern hours" is -5 to -4, "CET +/- 2 hours" is -1 to 3, "4 hours overlap with PST"
          is about -8 to -4); nulls when it does not.
        - When the posting is silent on where candidates may live or how they are hired, answer "unclear".
          Never guess. "likely" means the posting points that way but does not say it outright.
        - eligibility.quote is a verbatim sentence from the posting that supports the verdict, or null.
        - company_fact only for a company-wide hiring statement (e.g. "we hire contractors in any country",
          "all employees must live in Germany"), never for this role alone. Otherwise null.
        - requirements: every requirement the posting states (skills, years of experience, domain experience,
          languages, education), one entry each, close to the posting's words. importance: "must" for required /
          must have / minimum, "important" for strong experience or stated without qualifier, "nice" for nice to
          have / bonus / plus. match against the CV and the CV details: "strong" when the CV shows it (equivalent
          tools count: MariaDB for MySQL, Vue for "a modern JS framework"), "partial" when related or less than
          asked (4 years for 5+), "none" when the CV does not show it. evidence: the CV fact behind the match, or
          null. Do not list location, work-mode or hiring-route conditions here: those are eligibility.
        - languages_required: each spoken language the posting asks for, by its English name. level: A1 to C2 or
          native when the posting states or clearly implies one ("C1", "native speaker", "mother tongue"), "fluent"
          for a high level in vague words (fluent, excellent, business level), null when it names none. required:
          false when it is a plus or nice to have, or when any one of several languages will do ("German or
          English").
        - domain_overlap: business domains or kinds of systems the job works on that the CV also shows (e.g.
          "multi-tenant B2B SaaS", "invoicing"), or [].
        - red_flags: dealbreakers met, or a role far from the target roles. Not the seniority or the salary: the app
          compares them.
        - seniority: the role's level, one of student (intern, working student), junior, mid, senior, lead (lead,
          staff) or principal (principal, architect), from the title and the years asked; null when neither says.
        - manages_people: true for a people-manager role (Engineering Manager, Head of Engineering) whose job is
          leading people rather than the work itself; false for technical leads.
        - salary: the range the posting states, as numbers; currency: the ISO code; period: hour, month or year.
          Nulls for what it does not say.
        - employment_type: full_time, part_time, fixed_term (a contract for a set time), internship (also working
          student) or freelance_project (a short freelance gig), when the posting says; null when it does not.
        - A required security clearance, or hiring limited to citizens of a country, that the person does not meet
          makes the job not_eligible.
        - fit_score 0-100: your overall estimate of the fit. The app computes the score from the requirements;
          yours is used only when the posting lists none.
        - company_name, job_title, location_text: as written in the posting, or null.

        Job seeker profile:
        - Country of residence: {$text($p->residence_country)}
        - Citizenships: {$list($p->citizenships)}
        - Timezone: {$text($p->timezone)}
        - Can be hired as: {$list($routes)}
        - EU work authorization: {$yesNo($p->has_eu_work_authorization)}
        - Needs visa sponsorship to work on-site abroad: {$yesNo($p->needs_visa_sponsorship)}
        - Would relocate to: {$list($p->relocation_countries)}
        - Where and how they work: {$this->table($p)}
        - Commute area for on-site/hybrid: {$this->places($p)}
        - Target regions for remote jobs: {$list($p->target_regions)}; ranked first: {$list($p->priority_countries)}
        - Working hours window: {$this->window($p)}
        - Languages: {$this->languages($p)}
        - Target roles: {$text($p->target_roles)}
        - Seniority: {$text($p->seniority)}
        - Minimum salary: {$salary}
        - Must-have keywords: {$list($p->must_have_keywords)}
        - Must-not keywords: {$list($p->must_not_keywords)}
        - Dealbreakers: {$text($p->dealbreakers)}

        {$this->cvDetails($p->activeCv?->details)}
        CV:
        {$cv}
        PROMPT;
    }

    /** The profile's location table in plain words (LocationRules), one sentence per row. */
    private function table(Profile $p): string
    {
        return implode(' ', LocationRules::of($p)->describe($p));
    }

    private function places(Profile $p): string
    {
        $places = array_map(fn (array $x) => "within {$x['radius_km']} km of {$x['name']}, {$x['country']}", $p->places ?? []);

        return $places !== [] ? implode('; ', $places) : 'not set';
    }

    private function languages(Profile $p): string
    {
        $rows = array_map(
            fn (array $l) => implode(' ', array_filter([$l['language'], $l['level']], is_string(...))),
            $p->languages ?? [],
        );

        return $rows === [] ? 'none' : implode(', ', $rows);
    }

    private function window(Profile $p): string
    {
        $w = $p->timezoneWindow();
        $utc = fn (float $h) => 'UTC'.($h >= 0 ? '+' : '').rtrim(rtrim(number_format($h, 1), '0'), '.');

        return $w !== null ? "{$utc($w[0])} to {$utc($w[1])}" : 'not set';
    }

    /**
     * What was read out of the CV (CvExtraction), as compact lines; empty when the CV was not read yet.
     *
     * @param  CvDetails|null  $d
     */
    public function cvDetails(?array $d): string
    {
        if ($d === null) {
            return '';
        }
        $skills = implode(', ', array_map(
            fn (array $s) => $s['name'].' ('.$s['level'].($s['years'] !== null ? ", {$s['years']} yr" : '').')',
            $d['skills'],
        ));
        $domains = implode('; ', array_map(
            fn (array $x) => $x['name'].(filled($x['evidence']) ? " ({$x['evidence']})" : ''),
            $d['domains'],
        ));
        $lines = array_filter([
            $d['years_experience'] !== null ? "- Years of experience: {$d['years_experience']}" : null,
            $skills !== '' ? "- Skills (level, years): {$skills}" : null,
            $domains !== '' ? "- Domains: {$domains}" : null,
            filled($d['remote_work']) ? "- Remote work: {$d['remote_work']}" : null,
        ]);

        return $lines !== [] ? "CV details (read from the CV):\n".implode("\n", $lines)."\n\n" : '';
    }

    /** @param Collection<int, CompanyHiringFact> $facts */
    public function user(JobPosting $job, Collection $facts): string
    {
        $given = fn (?string $v) => filled($v) ? $v : 'not given';
        $known = $facts->isEmpty() ? 'none' : $facts
            ->map(fn ($f) => '- '.($f->can_hire ? 'Can' : 'Cannot')." hire people residing in {$f->country}: "
                ."{$given($f->evidence)} ({$f->source}, {$f->learned_at->toDateString()})")
            ->implode("\n");

        return <<<PROMPT
        Known facts about this company:
        {$known}

        Job posting
        Title: {$given($job->title)}
        Company: {$given($job->company?->name)}
        Location: {$given($job->location_text)}
        URL: {$given($job->url)}

        {$job->description}
        PROMPT;
    }
}
