<?php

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
                'google_client_id' => $settings->google_client_id,
                'has_client_secret' => filled($settings->google_client_secret),
            ],
            'redirectUri' => $gmail->redirectUri(),
            'account' => $account === null ? null : [
                'email' => $account->email,
                'last_synced_at' => $account->last_synced_at?->toIso8601String(),
                'last_error' => $account->last_error,
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'google_client_id' => ['required', 'string', 'max:255'],
            'google_client_secret' => ['nullable', 'string', 'max:255'],
        ]);
        if (blank($data['google_client_secret'] ?? null)) {
            unset($data['google_client_secret']); // empty field = keep the stored secret
        }
        AppSetting::current()->update($data);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Google client saved.')]);

        return to_route('email-settings.edit');
    }
}
