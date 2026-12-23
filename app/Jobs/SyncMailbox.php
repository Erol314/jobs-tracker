<?php

namespace App\Jobs;

use App\Enums\AssessmentMode;
use App\Enums\MailStatus;
use App\Mail\Gmail\GmailAuthFailed;
use App\Mail\Gmail\GmailClient;
use App\Mail\GmailQuery;
use App\Models\AppSetting;
use App\Models\JobPosting;
use App\Models\MailAccount;
use App\Models\MailMessage;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Looks in Gmail for new mail about the companies applied to, and stores it for Claude to sort. */
class SyncMailbox implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** New messages stored per run; the rest wait for the next run. */
    public const MAX_PER_RUN = 100;

    /** Message IDs read from the search per run (IDs only, cheap). */
    public const MAX_IDS = 500;

    public const FIRST_RUN_DAYS = 60;

    public function handle(GmailClient $gmail): void
    {
        $account = MailAccount::current();
        if ($account === null || filled($account->last_error)) {
            return; // not connected, or waiting for the owner to reconnect
        }

        $jobs = JobPosting::whereIn('stage', GmailQuery::activeStages())->whereNotNull('company_id')->with('company')->get();
        $after = $account->last_synced_at?->copy()->subHour() ?? $this->firstRunStart($jobs->min('created_at'));
        $query = GmailQuery::build($jobs->pluck('company.name')->filter()->values(), $after);
        if ($query === null) {
            $account->update(['last_synced_at' => now()]);

            return;
        }

        $status = AppSetting::current()->assessment_mode === AssessmentMode::Api ? MailStatus::Queued : MailStatus::Waiting;
        try {
            $ids = $gmail->search($account, $query, self::MAX_IDS);
            $known = MailMessage::whereIn('gmail_message_id', $ids)->pluck('gmail_message_id')->all();
            // Gmail lists newest first: store the oldest new ones first, so a capped run leaves only newer mail
            // for the next run, which starts from the same point because last_synced_at does not move.
            $new = array_reverse(array_values(array_diff($ids, $known)));
            $caughtUp = count($new) <= self::MAX_PER_RUN;
            foreach (array_slice($new, 0, self::MAX_PER_RUN) as $id) {
                $message = $gmail->message($account, $id);
                $stored = MailMessage::firstOrCreate(['gmail_message_id' => $message->id], [
                    'gmail_thread_id' => $message->threadId,
                    'from_name' => $message->fromName,
                    'from_email' => $message->fromEmail,
                    'subject' => $message->subject,
                    'snippet' => $message->snippet,
                    'received_at' => $message->receivedAt,
                    'status' => $status,
                ]);
                if ($stored->wasRecentlyCreated && $status === MailStatus::Queued) {
                    ClassifyReply::dispatch($stored->id);
                }
            }
        } catch (GmailAuthFailed $e) {
            $account->update(['last_error' => "Gmail access was refused ({$e->getMessage()}). Reconnect Gmail."]);

            return;
        }

        $account->update($caughtUp ? ['last_synced_at' => now(), 'last_error' => null] : ['last_error' => null]);
    }

    /** The earliest active application, but never more than FIRST_RUN_DAYS back. */
    private function firstRunStart(mixed $earliest): CarbonInterface
    {
        $limit = now()->subDays(self::FIRST_RUN_DAYS);

        return $earliest instanceof CarbonInterface && $earliest->isAfter($limit) ? $earliest : $limit;
    }
}
