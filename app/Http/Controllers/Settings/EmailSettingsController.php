<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Mail\Gmail\GmailClient;
use App\Models\AppSetting;
use App\Models\MailAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmailSettingsController extends Controller
{
    public function edit(GmailClient $gmail): Response
    {
        $settings = AppSetting::current();
        $account = MailAccount::current();

        return Inertia::render('settings/Email', [
            'settings' => [
                'google_project_id' => $settings->google_project_id,
                'google_client_id' => $settings->google_client_id,
                'has_client_secret' => filled($settings->google_client_secret),
            ],
            'redirectUri' => $gmail->redirectUri(),
            'account' => $account === null ? null : [
                'email' => $account->email,
                'provider' => $account->provider()->label(),
                'last_synced_at' => $account->last_synced_at?->toIso8601String(),
                'last_error' => $account->last_error,
                'last_check_result' => $account->last_check_result,
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        // Each wizard step saves only its own fields, so every field is optional on its own.
        $request->validate([
            'google_project_id' => ['sometimes', 'required', 'string', 'regex:/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/'],
            'google_client_id' => ['sometimes', 'required', 'string', 'max:255', 'ends_with:.apps.googleusercontent.com'],
            'google_client_secret' => ['nullable', 'string', 'max:255'],
        ], [
            'google_project_id.regex' => __('That does not look like a project ID. It is the lowercase one with dashes, e.g. jobs-tracker-123456, not the project name or number.'),
            'google_client_id.ends_with' => __('A client ID ends with .apps.googleusercontent.com. Copy the whole "Client ID" value.'),
        ]);
        $settings = AppSetting::current();
        if ($request->has('google_project_id')) {
            $settings->google_project_id = $request->string('google_project_id')->value();
        }
        if ($request->has('google_client_id')) {
            $settings->google_client_id = $request->string('google_client_id')->value();
        }
        if ($request->filled('google_client_secret')) { // empty field = keep the stored secret
            $settings->google_client_secret = $request->string('google_client_secret')->value();
        }
        $settings->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        return to_route('email-settings.edit');
    }
}
