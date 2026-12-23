<?php

namespace App\Http\Controllers;

use App\Jobs\SyncMailbox;
use App\Mail\Gmail\GmailAuthFailed;
use App\Mail\Gmail\GmailClient;
use App\Models\AppSetting;
use App\Models\MailAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** Connects Gmail through Google's OAuth consent screen, and disconnects it. */
class GmailConnectionController extends Controller
{
    private const STATE_KEY = 'gmail_oauth_state';

    public function connect(Request $request, GmailClient $gmail): RedirectResponse
    {
        $settings = AppSetting::current();
        if (blank($settings->google_client_id) || blank($settings->google_client_secret)) {
            return $this->back('error', __('Save the Google client ID and secret first.'));
        }
        $state = Str::random(40);
        $request->session()->put(self::STATE_KEY, $state);

        return redirect()->away($gmail->authUrl($state));
    }

    public function callback(Request $request, GmailClient $gmail): RedirectResponse
    {
        $expected = $request->session()->pull(self::STATE_KEY);
        abort_unless(is_string($expected) && hash_equals($expected, (string) $request->query('state')), 403);

        if ($request->filled('error') || ! $request->filled('code')) {
            return $this->back('error', __('Google did not connect Gmail (:error).', ['error' => $request->query('error', 'no code')]));
        }
        try {
            $account = $gmail->connect((string) $request->query('code'));
        } catch (GmailAuthFailed $e) {
            return $this->back('error', __('Gmail was not connected: :reason', ['reason' => $e->getMessage()]));
        }

        return $this->back('success', __('Gmail connected: :email', ['email' => $account->email]));
    }

    public function disconnect(GmailClient $gmail): RedirectResponse
    {
        $account = MailAccount::current();
        if ($account !== null) {
            $gmail->revoke($account);
            $account->delete();
        }

        return $this->back('success', __('Gmail disconnected.'));
    }

    public function check(): RedirectResponse
    {
        if (MailAccount::current() === null) {
            return $this->back('error', __('Connect Gmail first.'));
        }
        SyncMailbox::dispatch();

        return $this->back('success', __('Checking Gmail for replies…'));
    }

    private function back(string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return to_route('email-settings.edit');
    }
}
