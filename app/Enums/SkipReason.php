<?php

namespace App\Enums;

enum SkipReason: string
{
    case Keyword = 'keyword';

    /** A remote job limited to countries the owner can neither live nor relocate in. */
    case Location = 'location';
    case CompanyFact = 'company_fact';
    case NotEligible = 'not_eligible';
}
