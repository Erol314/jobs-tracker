<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\SyncMailbox;
use App\Models\MailAccount;
use App\Support\Text;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** What every mail provider shares once connected: check now (from Replies or Settings), and disconnect. */
class MailAccountController extends Controller
{
    public function check(): RedirectResponse
    {
        $account = MailAccount::current();
        if ($account === null) {
            return $this->back('error', Text::t('Connect a mailbox first.'));
        }
        try {
            SyncMailbox::dispatchSync(); // the owner is waiting for the answer; replies are still sorted in the queue
        } catch (ConnectionException|RequestException) {
            return $this->back('error', Text::t('The mailbox could not be reached. Try again in a minute.'));
        }
        $account->refresh();
        if (filled($account->last_error)) {
            return $this->back('error', $account->last_error);
        }

        return $this->back('success', (string) $account->last_check_result);
    }

    public function disconnect(): RedirectResponse
    {
        $account = MailAccount::current();
        if ($account !== null) {
            $account->provider()->revoke($account);
            $account->delete();
        }

        return $this->back('success', Text::t('Mailbox disconnected.'));
    }

    private function back(string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return back(fallback: route('email-settings.edit')); // to the page the owner clicked from
    }
}
