<?php

declare(strict_types=1);

namespace App\Assessment\Verdict;

/** Whether the job is remote, and from where: remote_worldwide, remote_regions, hybrid, onsite or unknown. */
final readonly class RemotePolicy
{
    /** @param  list<string>  $allowedRegions  countries or regions a remote job is limited to */
    public function __construct(
        public string $type = 'unknown',
        public array $allowedRegions = [],
    ) {}

    /** @return array{type: string, allowed_regions: list<string>} */
    public function toArray(): array
    {
        return ['type' => $this->type, 'allowed_regions' => $this->allowedRegions];
    }
}
