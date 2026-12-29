<?php

declare(strict_types=1);

namespace App\Usage;

use App\Models\AiCall;
use App\Models\AppSetting;

/**
 * What the side panel's meter shows: the pause switch and its reason, what Claude cost today and this month
 * (estimates, USD), and the budgets.
 */
final class AiSpend
{
    /**
     * @return array{paused: bool, reason: string|null, today: float, month: float, budget_day: float|null,
     *     budget_month: float|null}
     */
    public static function meter(): array
    {
        $s = AppSetting::current();

        return [
            'paused' => $s->ai_paused_at !== null,
            'reason' => $s->ai_paused_reason?->value,
            'today' => self::today(),
            'month' => self::month(),
            'budget_day' => $s->ai_budget_day,
            'budget_month' => $s->ai_budget_month,
        ];
    }

    public static function today(): float
    {
        return self::since(today());
    }

    public static function month(): float
    {
        return self::since(today()->startOfMonth());
    }

    private static function since(\DateTimeInterface $from): float
    {
        return round((float) AiCall::where('created_at', '>=', $from)->sum('cost_usd'), 4);
    }
}
