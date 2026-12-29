<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AssessmentMode;
use App\Enums\PauseReason;
use Illuminate\Database\Eloquent\Model;

/**
 * The install's single settings row.
 *
 * @property array<mixed>|null $stage_rules read only through StageRules::merge(), which checks every value
 */
class AppSetting extends Model
{
    #[\Override]
    protected $guarded = ['id'];

    #[\Override]
    protected function casts(): array
    {
        return [
            'claude_api_key' => 'encrypted',
            'google_client_secret' => 'encrypted',
            'himalayas_api_key' => 'encrypted',
            'max_assessments_per_day' => 'integer',
            'assessment_mode' => AssessmentMode::class,
            'auto_check_new_jobs' => 'boolean',
            'batch_checks' => 'boolean',
            'claude_code_batch_size' => 'integer',
            'stage_rules' => 'array',
            'ai_paused_at' => 'datetime',
            'ai_paused_reason' => PauseReason::class,
            'ai_budget_day' => 'float',
            'ai_budget_month' => 'float',
            'prices_checked_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        return self::first() ?? tap(self::create([]))->refresh();
    }
}
