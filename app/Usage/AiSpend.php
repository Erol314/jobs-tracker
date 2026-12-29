<?php

declare(strict_types=1);

namespace App\Usage;

use App\Assessment\AiUse;
use App\Models\AiCall;

/** What the side panel's meter shows: the pause switch and what Claude cost today and this month (estimates, USD). */
final class AiSpend
{
    /** @return array{paused: bool, today: float, month: float} */
    public static function meter(): array
    {
        return [
            'paused' => AiUse::paused(),
            'today' => self::since(today()),
            'month' => self::since(today()->startOfMonth()),
        ];
    }

    private static function since(\DateTimeInterface $from): float
    {
        return round((float) AiCall::where('created_at', '>=', $from)->sum('cost_usd'), 4);
    }
}
