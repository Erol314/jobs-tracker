<?php

declare(strict_types=1);

namespace App\Discovery\Json;

/** One job from its own address on a Rippling board (…/board/<slug>/jobs/<uuid>). */
final readonly class RipplingJob
{
    /**
     * @param  array{company?: string|null, role?: string|null}  $description  HTML: about the company, the role
     * @param  list<string>  $workLocations
     * @param  array{name?: string|null}  $department
     * @param  array{id?: string|null}  $employmentType  id is the readable one ("Salaried, full-time")
     */
    public function __construct(
        public string $uuid,
        public array $description = [],
        public array $workLocations = [],
        public array $department = [],
        public array $employmentType = [],
        public ?string $createdOn = null,
    ) {}
}
