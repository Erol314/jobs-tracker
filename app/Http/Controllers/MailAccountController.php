<?php

namespace App\Http\Controllers;

use App\Jobs\SyncMailbox;
use App\Models\MailAccount;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** What every mail provider shares once connected: check now, and disconnect. */
class MailAccountController extends Controller
{
    public function check(): RedirectResponse
    {
        if (MailAccount::current() === null) {
            return $this->back('error', __('Connect a mailbox first.'));
        }
        SyncMailbox::dispatch();

        return $this->back('success', __('Checking for replies…'));
    }

    public function disconnect(): RedirectResponse
    {
        $account = MailAccount::current();
        if ($account !== null) {
            $account->provider()->revoke($account);
            $account->delete();
        }

        return $this->back('success', __('Mailbox disconnected.'));
    }

    private function back(string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return to_route('email-settings.edit');
    }
}
