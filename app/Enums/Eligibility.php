<?php

declare(strict_types=1);

namespace App\Enums;

enum Eligibility: string
{
    case Eligible = 'eligible';
    case Likely = 'likely';
    case Unclear = 'unclear';
    case NotEligible = 'not_eligible';

    /** Sort order on the board: most hireable first. */
    public function rank(): int
    {
        return match ($this) {
            self::Eligible => 0,
            self::Likely => 1,
            self::Unclear => 2,
            self::NotEligible => 3,
        };
    }
}
