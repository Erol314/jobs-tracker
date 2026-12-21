<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClaudeSettingsController extends Controller
{
    public function edit(): Response
    {
        $s = AppSetting::current();

        return Inertia::render('settings/Claude', ['settings' => [
            'has_api_key' => filled($s->claude_api_key),
            'default_model' => $s->default_model,
            'recheck_model' => $s->recheck_model,
            'max_assessments_per_day' => $s->max_assessments_per_day,
        ]]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'claude_api_key' => ['nullable', 'string', 'max:500'],
            'default_model' => ['required', 'string', 'max:100'],
            'recheck_model' => ['required', 'string', 'max:100'],
            'max_assessments_per_day' => ['required', 'integer', 'min:1', 'max:5000'],
        ]);
        if (blank($data['claude_api_key'] ?? null)) {
            unset($data['claude_api_key']); // empty field = keep the stored key
        }

        AppSetting::current()->update($data);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Claude settings saved.')]);

        return to_route('claude-settings.edit');
    }
}
