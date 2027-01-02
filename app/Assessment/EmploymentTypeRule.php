<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Assessment\Verdict\Verdict;
use App\Enums\SkipReason;
use App\Models\Profile;

/** A job of a stated employment type the owner doesn't take is skipped (EmploymentType); an unsaid one isn't. */
final class EmploymentTypeRule
{
    /** @return array{0: SkipReason|null, 1: string|null, 2: list<string>} skip, its reason, no notes */
    public static function check(Profile $profile, Verdict $verdict): array
    {
        $type = EmploymentType::tryFrom($verdict->employmentType ?? '');
        if ($type === null || in_array($type->value, $profile->employmentTypes(), true)) {
            return [null, null, []];
        }

        return [SkipReason::EmploymentType, ucfirst($type->label()).': not a kind of job you take.', []];
    }
}
