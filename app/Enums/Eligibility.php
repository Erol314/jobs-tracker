<?php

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
        return array_search($this, self::cases(), true);
    }
}
