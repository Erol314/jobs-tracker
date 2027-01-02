<?php

declare(strict_types=1);

namespace App\Enums;

enum SkipReason: string
{
    case Keyword = 'keyword';

    /** A must-have keyword only in the description, on a board that returns every trade. */
    case KeywordInDescription = 'keyword_only_in_description';

    /** A remote job limited to countries the owner can neither live nor relocate in. */
    case Location = 'location';
    case CompanyFact = 'company_fact';

    /** The owner blocked the company after this job came in. */
    case BlockedCompany = 'blocked_company';
    case NotEligible = 'not_eligible';

    /** Hybrid or on-site, but the owner does not want that work mode. */
    case WorkMode = 'work_mode';

    /** Hybrid or on-site outside the owner's commute area and relocation countries. */
    case Distance = 'distance';

    /** Working hours outside the owner's timezone window, and not a strong enough fit to be worth it. */
    case Timezone = 'timezone';

    /** Remote, limited to other countries, and hiring only in ways the owner can't be hired (LocationCheck). */
    case HiringRoute = 'hiring_route';

    /** Too many steps above or below the owner's level, or a people-manager role they don't take (SeniorityRule). */
    case Seniority = 'seniority';

    /** A required language the owner doesn't speak, or a level well above theirs (LanguageRule). */
    case Language = 'language';

    /** The stated top of the pay range is below the owner's minimum, in their currency (SalaryRule). */
    case Salary = 'salary';

    /** A part-time, internship or other employment type the owner doesn't take (EmploymentTypeRule). */
    case EmploymentType = 'employment_type';

    /** Reasons decided from a finished check, which a later check or a profile change may lift again. */
    public function fromCheck(): bool
    {
        return in_array($this, [self::NotEligible, self::WorkMode, self::Distance, self::Timezone,
            self::HiringRoute, self::Seniority, self::Language,
            self::Salary, self::EmploymentType], true);
    }
}
