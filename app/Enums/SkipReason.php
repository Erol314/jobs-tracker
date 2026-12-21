<?php

namespace App\Enums;

enum SkipReason: string
{
    case Keyword = 'keyword';
    case CompanyFact = 'company_fact';
    case NotEligible = 'not_eligible';
}
