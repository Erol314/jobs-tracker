<?php

declare(strict_types=1);

namespace App\Assessment;

/** How long and how much the job is worked, as a posting states it. */
enum EmploymentType: string
{
    case FullTime = 'full_time';
    case PartTime = 'part_time';
    case FixedTerm = 'fixed_term';
    case Internship = 'internship';
    case FreelanceProject = 'freelance_project';

    /** Taken by a profile that hasn't chosen: part-time and internships are the exceptions people opt into. */
    public const DEFAULTS = ['full_time', 'fixed_term', 'freelance_project'];

    public function label(): string
    {
        return match ($this) {
            self::FullTime => 'full-time',
            self::PartTime => 'part-time',
            self::FixedTerm => 'fixed-term',
            self::Internship => 'internship or working student',
            self::FreelanceProject => 'freelance project',
        };
    }
}
