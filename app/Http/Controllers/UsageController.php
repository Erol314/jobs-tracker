<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AssessmentMode;
use App\Models\AppSetting;
use App\Usage\UsageReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Where Claude's tokens went: per day, action, job board and model, and the latest calls. */
class UsageController extends Controller
{
    public function index(Request $request): Response
    {
        $period = $request->string('period')->value();
        $period = in_array($period, UsageReport::PERIODS, true) ? $period : '30d';

        return Inertia::render('Usage/Index', [
            'period' => $period,
            ...UsageReport::for($period)->toArray(),
            'claudeCode' => AppSetting::current()->assessment_mode === AssessmentMode::ClaudeCode,
            'pricesCheckedAt' => AppSetting::current()->prices_checked_at?->toIso8601String(),
        ]);
    }
}
