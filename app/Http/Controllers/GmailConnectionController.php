<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Mail\Gmail\GmailClient;
use App\Mail\MailAuthFailed;
use App\Models\AppSetting;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** The Gmail provider's connect flow: Google's OAuth consent screen and its callback. */
class GmailConnectionController extends Controller
{
    private const STATE_KEY = 'gmail_oauth_state';

    public function connect(Request $request, GmailClient $gmail): RedirectResponse
    {
        $settings = AppSetting::current();
        if (blank($settings->google_client_id) || blank($settings->google_client_secret)) {
            return $this->back('error', Text::t('Save the Google client ID and secret first.'));
        }
        $state = Str::random(40);
        $request->session()->put(self::STATE_KEY, $state);

        return redirect()->away($gmail->authUrl($state));
    }

    public function callback(Request $request, GmailClient $gmail): RedirectResponse
    {
        $expected = $request->session()->pull(self::STATE_KEY);
        $state = $request->string('state', '', strict: true)->value();
        abort_unless(is_string($expected) && hash_equals($expected, $state), 403);

        if ($request->filled('error') || ! $request->filled('code')) {
            return $this->back('error', Text::t('Google did not connect Gmail (:error).', [
                'error' => $request->string('error', 'no code', strict: true)->value(),
            ]));
        }
        try {
            $account = $gmail->connect($request->string('code', '', strict: true)->value());
        } catch (MailAuthFailed $e) {
            return $this->back('error', Text::t('Gmail was not connected: :reason', ['reason' => $e->getMessage()]));
        }

        return $this->back('success', Text::t('Gmail connected: :email', ['email' => $account->email]));
    }

    private function back(string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return to_route('email-settings.edit');
    }
}
