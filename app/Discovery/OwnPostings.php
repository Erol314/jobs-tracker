<?php

declare(strict_types=1);

namespace App\Discovery;

use App\Discovery\Boards\CompanyBoard;
use App\Enums\Stage;
use App\Location\ApplyBlock;
use App\Models\AtsCompany;
use App\Models\CompanyLead;
use App\Models\JobPosting;
use App\Models\Profile;
use Illuminate\Support\Str;

/**
 * Looks for the company's own posting of jobs a board won't let the owner apply to (ApplyBlock with nowhere else to
 * go), still in the Inbox or To apply, a few per run. The company's board is one on the lists, one a lead found, or
 * one LearnCompanies::board() finds (then added as learned); the board is asked for the job by title
 * (CompanyBoard::find). A match is added to also_seen with where that board places the job, so ApplyLinks makes it
 * the job's "Open posting". Each job is looked up once; one whose host limited waits for the next run.
 */
final class OwnPostings
{
    public function __construct(private readonly LearnCompanies $learn) {}

    /** @return array{checked: int, found: int} */
    public function run(int $limit): array
    {
        $boards = Boards::all();
        $companyBoards = array_filter($boards, fn (Board $b) => $b instanceof CompanyBoard);
        $gating = array_keys(array_filter($boards, fn (Board $b) => $b instanceof GatesApply));
        $profile = Profile::current();
        $jobs = JobPosting::with('company')->whereIn('source', $gating)->whereNull('own_posting_checked_at')
            ->whereNull('skip_reason')->whereIn('stage', [Stage::Inbox, Stage::ToApply])->orderBy('id')->get()
            ->filter(fn (JobPosting $job) => (ApplyBlock::for($job, $profile, $boards)['elsewhere'] ?? null) === [])
            ->take($limit);
        $listed = $jobs->isEmpty() ? [] : $this->listed();
        $found = [];
        $checked = 0;
        $added = 0;
        foreach ($jobs as $job) {
            $key = CompanyLeads::key($job->company?->name);
            if ($key !== null && ! array_key_exists($key, $found)) {
                $found[$key] = $listed[$key] ?? $this->board($job, $key);
            }
            $board = $key === null ? null : $found[$key];
            if ($board === false || ($board !== null && in_array($board[0], $this->learn->skipped(), true))) {
                continue; // a host it needs could not be asked: next run
            }
            $host = $board === null ? null : $companyBoards[$board[0]] ?? null; // null: no board, or not one we read
            if ($board !== null && $host !== null) {
                $posting = $host->find($board[1], (string) $job->title);
                if ($posting === false) {
                    $this->learn->skip($board[0]);

                    continue;
                }
                $added += $posting !== null && $this->remember($job, $board[0], $posting) ? 1 : 0;
            }
            $job->update(['own_posting_checked_at' => now()]);
            $checked++;
        }

        return ['checked' => $checked, 'found' => $added];
    }

    /** Adds the company's posting to the job's addresses; false when the job has that address already. */
    private function remember(JobPosting $job, string $provider, FoundPosting $posting): bool
    {
        $seen = $job->also_seen ?? [];
        if ($posting->url === $job->url || in_array($posting->url, array_column($seen, 'url'), true)) {
            return false;
        }
        $job->update(['also_seen' => [...$seen, ['source' => $provider, 'url' => $posting->url,
            'location' => $posting->location]]]);

        return true;
    }

    /**
     * The company's board as provider and token: a found lead's, or one LearnCompanies finds (added as learned, the
     * lead marked found); null when there is none, false when a host it needed could not be asked.
     *
     * @return array{0: string, 1: string}|false|null
     */
    private function board(JobPosting $job, string $key): array|false|null
    {
        $lead = CompanyLead::where('name_key', $key)->first();
        if ($lead?->status === CompanyLead::FOUND && $lead->provider !== null && $lead->token !== null) {
            return [$lead->provider, $lead->token];
        }
        $name = (string) $job->company?->name;
        $links = [...($lead->links ?? []), ...CompanyLeads::links($job->description ?? '')];
        $board = $this->learn->board($name, $job->title, $lead->hints ?? [], $links);
        if (! is_array($board)) {
            return $board;
        }
        [$provider, $token, $boardName] = $board;
        LearnCompanies::add($provider, $token, $boardName ?? $name);
        $lead?->update(['status' => CompanyLead::FOUND, 'provider' => $provider, 'token' => $token,
            'tried_at' => now()]);

        return [$provider, $token];
    }

    /** @return array<string, array{0: string, 1: string}> the enabled boards on the lists, by company name key */
    private function listed(): array
    {
        $listed = [];
        foreach (AtsCompany::where('enabled', true)->whereNull('gone_at')->get(['provider', 'token', 'name']) as $c) {
            foreach ([$c->name, Str::after($c->token, ':')] as $name) {
                $key = CompanyLeads::key($name);
                if ($key !== null) {
                    $listed[$key] ??= [$c->provider, $c->token];
                }
            }
        }

        return $listed;
    }
}
