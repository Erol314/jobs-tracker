<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Usage\AiBudget;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Daily and monthly spend limits for Claude. */
class AiSpendSettingsController extends Controller
{
    public function edit(): Response
    {
        $s = AppSetting::current();

        return Inertia::render('settings/AiSpend', [
            'budgets' => ['day' => $s->ai_budget_day, 'month' => $s->ai_budget_month],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'budget_day' => ['nullable', 'numeric', 'min:0.01', 'max:100000'],
            'budget_month' => ['nullable', 'numeric', 'min:0.01', 'max:1000000',
                Rule::when($request->filled('budget_day'), ['gte:budget_day'])],
        ], ['budget_month.gte' => __('The monthly budget can\'t be below the daily one.')]);
        AppSetting::current()->update([
            'ai_budget_day' => $request->filled('budget_day') ? $request->float('budget_day') : null,
            'ai_budget_month' => $request->filled('budget_month') ? $request->float('budget_month') : null,
        ]);
        // A raised budget lifts its pause; one set below today's spend pauses at once.
        $started = AiBudget::liftEnded(monthToo: true);
        AiBudget::enforce();
        Inertia::flash('toast', ['type' => 'success', 'message' => $started === 0
            ? __('Budgets saved.')
            : __('Budgets saved. AI use is on again: :n held task(s) started.', ['n' => $started])]);

        return to_route('ai-spend-settings.edit');
    }
}
