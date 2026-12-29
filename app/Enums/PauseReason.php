<?php

declare(strict_types=1);

namespace App\Enums;

/** Why AI use is paused. */
enum PauseReason: string
{
    /** The owner pressed Pause. */
    case Owner = 'owner';

    /** Today's spend reached the daily budget. Lifts itself the next day. */
    case DayBudget = 'day_budget';

    /** This month's spend reached the monthly budget. Waits for the owner. */
    case MonthBudget = 'month_budget';
}
