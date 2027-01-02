<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Assessment\Verdict\Verdict;
use App\Enums\SkipReason;
use App\Models\Profile;

/**
 * A job whose stated top of the range is below the owner's monthly minimum is skipped (Salary). Only in the
 * profile's currency and for a monthly or yearly range (a year counts as 12 months): no exchange rates, no guessing
 * hours, so the rule is never wrong, only silent.
 */
final class SalaryRule
{
    private const MONTHS = ['month' => 1, 'monthly' => 1, 'year' => 12, 'yearly' => 12, 'annual' => 12];

    /** @return array{0: SkipReason|null, 1: string|null, 2: list<string>} skip, its reason, no notes */
    public static function check(Profile $profile, Verdict $verdict): array
    {
        $salary = $verdict->salary;
        $months = self::MONTHS[strtolower($salary->period ?? '')] ?? null;
        $currency = $profile->salary_currency;
        if ($salary->max === null || $months === null || ($profile->min_salary ?? 0) <= 0 || blank($currency)
            || strcasecmp($salary->currency ?? '', $currency) !== 0) {
            return [null, null, []];
        }
        $monthly = intdiv($salary->max, $months);
        if ($monthly >= $profile->min_salary) {
            return [null, null, []];
        }
        $a = fn (int $n) => number_format($n)." {$currency}";

        $year = $months === 12 ? " ({$a($salary->max)} a year)" : '';

        return [SkipReason::Salary, "Pays at most {$a($monthly)} a month{$year}: your minimum is "
            ."{$a($profile->min_salary)}.", []];
    }
}
