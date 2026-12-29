<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AssessmentMode;
use App\Enums\MailStatus;
use App\Mail\FoundMessage;
use App\Mail\MailAuthFailed;
use App\Mail\MailProviders;
use App\Mail\MailSearch;
use App\Mail\Replies;
use App\Mail\ReplyClassification;
use App\Models\AppSetting;
use App\Models\JobPosting;
use App\Models\MailAccount;
use App\Models\MailMessage;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Looks in the connected mailbox for new mail about the companies applied to, and stores it for Claude to sort. */
class SyncMailbox implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** New messages stored per run; the rest wait for the next run. */
    public const MAX_PER_RUN = 100;

    /** Message IDs read from the search per run (IDs only, cheap). */
    public const MAX_IDS = 500;

    /** How far back mail is searched for a company not watched before, when its job's posting date is unknown. */
    public const LOOKBACK_DAYS = 60;

    public const NOTHING_TO_WATCH = 'No jobs in To apply, Applied, Interviewing or Offer: nothing to look for.';

    public function handle(): void
    {
        $account = MailAccount::current();
        if ($account === null || filled($account->last_error)) {
            return; // not connected, or waiting for the owner to reconnect
        }

        $jobs = JobPosting::whereIn('stage', ReplyClassification::activeStages())->whereNotNull('company_id')->with('company')->get();
        $names = MailSearch::make($jobs->map(fn (JobPosting $job) => $job->company?->name), now())->companyNames;
        if ($names === []) {
            $account->update(['last_synced_at' => now(), 'watched_companies' => [], 'last_check_result' => self::NOTHING_TO_WATCH]);

            return;
        }

        $status = AppSetting::current()->assessment_mode === AssessmentMode::Api ? MailStatus::Queued : MailStatus::Waiting;
        try {
            $provider = MailProviders::for($account);
            $ids = [];
            foreach ($this->searches($account, $jobs, $names) as $search) {
                $ids = [...$ids, ...$provider->search($account, $search, self::MAX_IDS)];
            }
            $ids = array_values(array_unique($ids));
            $known = MailMessage::where('provider', $account->provider)->whereIn('provider_message_id', $ids)
                ->get(['provider_message_id'])->map(fn (MailMessage $m) => $m->provider_message_id)->all();
            // Providers list newest first: store the oldest new ones first, so a capped run leaves only newer mail
            // for the next run, which starts from the same point because last_synced_at does not move.
            $new = array_reverse(array_values(array_diff($ids, $known)));
            $caughtUp = count($new) <= self::MAX_PER_RUN;
            $stored = 0;
            foreach (array_slice($new, 0, self::MAX_PER_RUN) as $id) {
                $message = $provider->message($account, $id);
                $row = MailMessage::firstOrCreate(['provider' => $account->provider, 'provider_message_id' => $message->id], [
                    'thread_id' => $message->threadId,
                    'from_name' => $message->fromName,
                    'from_email' => $message->fromEmail,
                    'subject' => $message->subject,
                    'snippet' => $message->snippet,
                    'received_at' => $message->receivedAt,
                    'status' => $status,
                    'job_posting_id' => $this->likelyJob($message, $jobs),
                ]);
                if ($row->wasRecentlyCreated) {
                    $stored++;
                    if ($status === MailStatus::Queued) {
                        ClassifyReply::dispatch($row->id);
                    }
                }
            }
        } catch (MailAuthFailed $e) {
            $account->update(['last_error' => "Access to the mailbox was refused ({$e->getMessage()}). Reconnect it."]);

            return;
        }
        if ($stored > 0 && $status === MailStatus::Waiting) {
            Replies::sortInClaudeCode(); // Claude Code mode: sort them now, without waiting for the owner
        }

        $result = self::describe(count($names), $stored, $caughtUp);
        $account->update($caughtUp
            ? ['last_synced_at' => now(), 'watched_companies' => self::keys($names), 'last_error' => null, 'last_check_result' => $result]
            : ['last_error' => null, 'last_check_result' => $result]);
    }

    /**
     * Names the last complete check covered are searched from an hour before it; a name new since then (its job just
     * moved to Applied, or this is the first check) is searched back to its job's posting date, or LOOKBACK_DAYS.
     *
     * @param  Collection<int, JobPosting>  $jobs
     * @param  list<string>  $names
     * @return list<MailSearch>
     */
    private function searches(MailAccount $account, Collection $jobs, array $names): array
    {
        $watched = $account->last_synced_at === null ? [] : ($account->watched_companies ?? []);
        $old = array_values(array_filter($names, fn (string $name) => in_array(mb_strtolower($name), $watched, true)));
        $new = array_values(array_diff($names, $old));

        $searches = [];
        if ($old !== [] && $account->last_synced_at !== null) {
            $searches[] = new MailSearch($old, $account->last_synced_at->copy()->subHour());
        }
        if ($new !== []) {
            $searches[] = new MailSearch($new, $this->lookbackStart($jobs, self::keys($new)));
        }

        return $searches;
    }

    /**
     * The earliest posting date among these companies' jobs, never more than LOOKBACK_DAYS back.
     *
     * @param  Collection<int, JobPosting>  $jobs
     * @param  list<string>  $keys  lower-case clean company names
     */
    private function lookbackStart(Collection $jobs, array $keys): CarbonInterface
    {
        $limit = now()->subDays(self::LOOKBACK_DAYS);
        $start = null;
        foreach ($jobs as $job) {
            if (! in_array(mb_strtolower(MailSearch::cleanName((string) $job->company?->name)), $keys, true)) {
                continue;
            }
            $from = $job->posted_at ?? $limit; // a job added by hand may have been applied to long before
            $start = $start === null || $from->isBefore($start) ? $from : $start;
        }

        return $start === null || $start->isBefore($limit) ? $limit : $start;
    }

    /**
     * The job a new message is most likely about, so it shows on that job before Claude has read it: the one active
     * job whose company the sender, subject or preview names (or the only company searched for). Claude decides.
     *
     * @param  Collection<int, JobPosting>  $jobs
     */
    private function likelyJob(FoundMessage $message, Collection $jobs): ?int
    {
        $text = mb_strtolower(implode(' ', [$message->fromName, $message->fromEmail, $message->subject, $message->snippet]));
        // The sender's domain names the company too: mail.synmatch.app → "synmatch", which starts "Synmatch AI".
        $parts = explode('.', mb_strtolower((string) str($message->fromEmail)->after('@')));
        $label = str_replace('-', '', $parts[count($parts) - 2] ?? ''); // none for a bare name
        $byCompany = $jobs->groupBy(fn (JobPosting $job) => mb_strtolower(MailSearch::cleanName((string) $job->company?->name)));
        $named = $byCompany->filter(fn (Collection $group, string $name) => $name !== ''
            && (str_contains($text, $name) || (mb_strlen($label) >= 4 && str_starts_with(str_replace([' ', '.', '-'], '', $name), $label))));
        if ($named->isEmpty() && $byCompany->count() === 1) {
            $named = $byCompany;
        }
        // One company named, with one active application: groups are never empty, so that is one job.
        $only = $named->count() === 1 ? $named->first() : null;

        return $only?->count() === 1 ? $only->first()?->id : null;
    }

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    private static function keys(array $names): array
    {
        return array_map(mb_strtolower(...), $names);
    }

    private static function describe(int $companies, int $stored, bool $caughtUp): string
    {
        $looked = 'Looked for '.$companies.' '.Str::plural('company', $companies).': ';
        if ($stored === 0) {
            return $looked.'nothing new.';
        }

        return $looked.$stored.' new '.Str::plural('message', $stored).($caughtUp ? '.' : ', more on the next check.');
    }
}
