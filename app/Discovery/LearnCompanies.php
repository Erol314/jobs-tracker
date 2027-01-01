<?php

declare(strict_types=1);

namespace App\Discovery;

use App\Discovery\Boards\CompanyBoard;
use App\Models\AtsCompany;
use App\Models\CompanyLead;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Looks for the Greenhouse, Ashby, Lever or Workable board of the companies CompanyLeads remembered, a few per run,
 * and adds each board it finds as a "learned" company. A board the posting linked to is taken as it is. A guessed one
 * (the board's hints, the name with dashes, the name run together) only when it lists the job the company was seen
 * with or gives the same company name: a common word can be another company's board. Workable is never guessed: it
 * blocks an IP after a handful of requests (measured 2027-01-01), which would also stop its regular reading.
 * A host that limits or fails is left alone for the rest of the run; a company is marked missing only when every host
 * it needed answered, otherwise it waits for the next run.
 */
final class LearnCompanies
{
    /** The hosts guessed on, in this order. */
    private const GUESSED = ['greenhouse', 'ashby', 'lever'];

    /** @var array<string, true> hosts that limited or failed during this run */
    private array $skipped = [];

    /** @return array{tried: int, found: int, skipped: list<string>} skipped: the hosts left alone for this run */
    public function run(int $limit): array
    {
        $this->skipped = [];
        $boards = array_filter(Boards::all(), fn (Board $b) => $b instanceof CompanyBoard);
        $tried = 0;
        $found = 0;
        $leads = CompanyLead::where('status', CompanyLead::PENDING)->orderBy('created_at')->orderBy('id')
            ->limit($limit)->get();
        foreach ($leads as $lead) {
            $board = $this->resolve($lead, $boards);
            if ($board === false) {
                continue; // a host it needed could not be asked: next run
            }
            $tried++;
            if ($board === null) {
                $lead->update(['status' => CompanyLead::MISSING, 'tried_at' => now()]);

                continue;
            }
            [$provider, $token, $name] = $board;
            AtsCompany::firstOrCreate(['provider' => $provider, 'token' => $token], [
                'name' => Str::limit($name ?? $lead->name, 200, ''), 'origin' => AtsCompany::LEARNED, 'enabled' => true,
            ]);
            $lead->update([
                'status' => CompanyLead::FOUND, 'provider' => $provider, 'token' => $token, 'tried_at' => now(),
            ]);
            $found++;
        }

        return ['tried' => $tried, 'found' => $found, 'skipped' => array_keys($this->skipped)];
    }

    /**
     * The company's board as provider, token and the name the board gives; null when there is none, false when a
     * host it needed could not be asked.
     *
     * @param  array<string, CompanyBoard>  $boards
     * @return array{0: string, 1: string, 2: string|null}|false|null
     */
    private function resolve(CompanyLead $lead, array $boards): array|false|null
    {
        $undecided = false;
        foreach ($lead->links as ['provider' => $provider, 'token' => $token]) {
            $probe = isset($boards[$provider]) ? $this->probe($boards[$provider], $token) : null;
            if ($probe === false) {
                $undecided = true;
            } elseif ($probe !== null) {
                return [$provider, $token, $probe['name']];
            }
        }
        $title = CompanyLeads::key($lead->title);
        foreach (self::GUESSED as $provider) {
            $board = $boards[$provider] ?? null;
            if ($board === null) {
                continue;
            }
            foreach ($this->guesses($lead) as $token) {
                $probe = $this->probe($board, $token);
                if ($probe === false) {
                    $undecided = true;

                    break;
                }
                $sameJob = $probe !== null && $title !== null
                    && in_array($title, array_map(CompanyLeads::key(...), $probe['titles']), true);
                if ($sameJob || ($probe !== null && CompanyLeads::key($probe['name']) === $lead->name_key)) {
                    return [$provider, $token, $probe['name']];
                }
            }
        }

        return $undecided ? false : null;
    }

    /**
     * The board when it exists; null when it doesn't, false when the host limits requests or could not be asked.
     *
     * @return array{name: string|null, titles: list<string>}|false|null
     */
    private function probe(CompanyBoard $board, string $token): array|false|null
    {
        if (isset($this->skipped[$board->key()])) {
            return false;
        }
        try {
            $probe = $board->probe($token);
        } catch (Throwable $e) {
            Log::warning($board->name().": {$token} could not be checked: {$e->getMessage()}");
            $this->skipped[$board->key()] = true;

            return false;
        }
        if ($probe['status'] === 'ok') {
            return ['name' => $probe['name'], 'titles' => $probe['titles']];
        }
        if ($probe['status'] === 'missing') {
            return null;
        }
        Log::info($board->name().": {$probe['status']}, left alone for the rest of this run");
        $this->skipped[$board->key()] = true;

        return false;
    }

    /** @return list<string> the tokens to try: the board's hints, then the name with dashes and run together */
    private function guesses(CompanyLead $lead): array
    {
        $words = trim((string) preg_replace('/[^a-z0-9]+/', '-', Str::lower(Str::ascii($lead->name))), '-');

        return array_values(array_unique(array_filter(
            [...$lead->hints, $words, str_replace('-', '', $words)],
            fn (string $t) => preg_match('/^[a-z0-9][a-z0-9._-]{1,119}$/', $t) === 1,
        )));
    }
}
