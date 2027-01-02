<?php

declare(strict_types=1);

namespace App\Assessment\Verdict;

use App\Enums\Eligibility;
use App\Support\LooseJson;
use Illuminate\Support\Facades\Log;

/**
 * Claude's assessment of one job posting (AssessmentSchema), read into typed objects where it comes in: from the API,
 * from Claude Code through MCP, or from a stored row.
 *
 * Every field is optional. Claude Code is not held to the schema the way the API is, and old stored verdicts differ
 * from today's schema, so a missing or broken field takes its default and the rest of the answer is kept: a missing
 * eligibility verdict reads as unclear, which sends the job to the owner.
 */
final readonly class Verdict
{
    /** @var list<Requirement> the ones with text, at most 40 */
    public array $requirements;

    /**
     * @param  list<string>  $contractTypes  employment, contractor, eor or unknown
     * @param  list<LanguageRequirement>  $languagesRequired
     * @param  list<Requirement>  $requirements
     * @param  list<string>  $domainOverlap  business domains the job shares with the CV
     * @param  list<string>  $redFlags
     * @param  int|null  $fitScore  Claude's own estimate, used only when the posting lists no requirements
     */
    public function __construct(
        public ?string $companyName = null,
        public ?string $jobTitle = null,
        public ?string $locationText = null,
        public EligibilityAnswer $eligibility = new EligibilityAnswer,
        public RemotePolicy $remotePolicy = new RemotePolicy,
        public WorkLocation $workLocation = new WorkLocation,
        public ?string $companyCountry = null,
        public TimezoneRequirement $timezoneRequirement = new TimezoneRequirement,
        public array $contractTypes = [],
        public string $visaSponsorship = 'unknown',
        public string $relocation = 'unknown',
        public array $languagesRequired = [],
        public Salary $salary = new Salary,
        public ?string $seniority = null,
        public bool $managesPeople = false,
        public ?string $employmentType = null,
        array $requirements = [],
        public array $domainOverlap = [],
        public array $redFlags = [],
        public ?int $fitScore = null,
        public ?string $summary = null,
        public ?CompanyFact $companyFact = null,
    ) {
        $this->requirements = array_slice(
            array_values(array_filter($requirements, fn (Requirement $r) => $r->text !== '')),
            0,
            40,
        );
    }

    /**
     * Reads Claude's answer. A null value counts as not given; a broken value is dropped and logged; a requirement
     * that does not fit is left out on its own, so one broken line does not cost the others.
     *
     * @param  string  $label  who is logged, e.g. "Claude: assessment 12"
     */
    #[\NoDiscard]
    public static function fromAnswer(mixed $answer, string $label): self
    {
        if (! is_array($answer)) {
            Log::warning("{$label}: not an object, read as unclear");

            return new self;
        }
        $answer = array_filter($answer, fn (mixed $value) => $value !== null);
        if (is_array($answer['languages_required'] ?? null)) {
            // Before languages carried a level, the list held names only: none of them counts as required.
            $answer['languages_required'] = LooseJson::fittingItems(LanguageRequirement::class, array_map(
                fn (mixed $l) => is_string($l) ? ['language' => $l, 'required' => false] : $l,
                $answer['languages_required'],
            ), "{$label}: language");
        }
        if (array_key_exists('requirements', $answer)) {
            $answer['requirements'] = LooseJson::fittingItems(
                Requirement::class,
                $answer['requirements'],
                "{$label}: requirement",
            );
        }

        return LooseJson::map(self::class, $answer, $label) ?? new self;
    }

    public function eligibility(): Eligibility
    {
        return $this->eligibility->eligibility();
    }

    /**
     * The verdict as it is stored, in the schema's keys: the job page reads it as it is.
     *
     * @return array{
     *     company_name: string|null, job_title: string|null, location_text: string|null,
     *     eligibility: array{verdict: string, reason: string|null, quote: string|null, only_country_limit: bool},
     *     remote_policy: array{type: string, allowed_regions: list<string>},
     *     work_location: array{city: string|null, country: string|null},
     *     company_country: string|null,
     *     timezone_requirement: array{utc_from: int|float|null, utc_to: int|float|null, quote: string|null},
     *     contract_types: list<string>, visa_sponsorship: string, relocation: string,
     *     languages_required: list<array{language: string, level: string|null, required: bool}>,
     *     salary: array{min: int|null, max: int|null, currency: string|null, period: string|null},
     *     seniority: string|null, manages_people: bool, employment_type: string|null,
     *     requirements: list<array{text: string, importance: string, category: string, match: string,
     *         evidence: string|null}>,
     *     domain_overlap: list<string>, red_flags: list<string>, fit_score: int|null, summary: string|null,
     *     company_fact: array{can_hire: bool, routes: list<string>, evidence: string|null}|null,
     * }
     */
    public function toArray(): array
    {
        return [
            'company_name' => $this->companyName,
            'job_title' => $this->jobTitle,
            'location_text' => $this->locationText,
            'eligibility' => $this->eligibility->toArray(),
            'remote_policy' => $this->remotePolicy->toArray(),
            'work_location' => $this->workLocation->toArray(),
            'company_country' => $this->companyCountry,
            'timezone_requirement' => $this->timezoneRequirement->toArray(),
            'contract_types' => $this->contractTypes,
            'visa_sponsorship' => $this->visaSponsorship,
            'relocation' => $this->relocation,
            'languages_required' => array_map(fn (LanguageRequirement $l) => $l->toArray(), $this->languagesRequired),
            'salary' => $this->salary->toArray(),
            'seniority' => $this->seniority,
            'manages_people' => $this->managesPeople,
            'employment_type' => $this->employmentType,
            'requirements' => array_map(fn (Requirement $r) => $r->toArray(), $this->requirements),
            'domain_overlap' => $this->domainOverlap,
            'red_flags' => $this->redFlags,
            'fit_score' => $this->fitScore,
            'summary' => $this->summary,
            'company_fact' => $this->companyFact?->toArray(),
        ];
    }
}
