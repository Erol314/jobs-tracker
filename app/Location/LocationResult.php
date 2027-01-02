<?php

declare(strict_types=1);

namespace App\Location;

use App\Enums\Eligibility;
use App\Enums\SkipReason;

/** What the app's location rule decided for a checked job (LocationCheck), stored with the verdict. */
final readonly class LocationResult
{
    /**
     * @param  SkipReason|null  $skip  why the job leaves the Inbox, if it does
     * @param  int|null  $distanceKm  from the nearest of the owner's places, for a hybrid or on-site job
     * @param  bool  $timezoneMismatch  working hours outside the owner's window
     * @param  bool  $priority  tied to one of the owner's priority countries
     * @param  Eligibility|null  $eligibility  the hiring-route rule's verdict in place of Claude's ("unclear")
     * @param  bool  $askThem  remote from another country, and the posting doesn't say how it hires
     * @param  list<string>  $notes  short notes for the card from the app's other rules ("stretch role")
     */
    public function __construct(
        public ?SkipReason $skip = null,
        public ?string $reason = null,
        public ?int $distanceKm = null,
        public bool $timezoneMismatch = false,
        public bool $priority = false,
        public ?Eligibility $eligibility = null,
        public bool $askThem = false,
        public array $notes = [],
    ) {}

    /**
     * @return array{skip: string|null, reason: string|null, distance_km: int|null, timezone_mismatch: bool,
     *     priority: bool, eligibility: string|null, ask_them: bool, notes: list<string>}
     */
    public function toArray(): array
    {
        return ['skip' => $this->skip?->value, 'reason' => $this->reason, 'distance_km' => $this->distanceKm,
            'timezone_mismatch' => $this->timezoneMismatch, 'priority' => $this->priority,
            'eligibility' => $this->eligibility?->value, 'ask_them' => $this->askThem, 'notes' => $this->notes];
    }
}
