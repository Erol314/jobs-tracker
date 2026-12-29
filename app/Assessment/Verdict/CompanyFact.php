<?php

declare(strict_types=1);

namespace App\Assessment\Verdict;

/** What Claude learned about whether the company can hire someone in the owner's country, and how. */
final readonly class CompanyFact
{
    /** @param  list<string>  $routes  e.g. "employer of record", "contractor" */
    public function __construct(
        public bool $canHire = false,
        public array $routes = [],
        public ?string $evidence = null,
    ) {}

    /** @return array{can_hire: bool, routes: list<string>, evidence: string|null} */
    public function toArray(): array
    {
        return ['can_hire' => $this->canHire, 'routes' => $this->routes, 'evidence' => $this->evidence];
    }
}
