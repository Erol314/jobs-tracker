<?php

declare(strict_types=1);

namespace App\Discovery\Boards;

use App\Discovery\AtsCompanies;
use App\Discovery\Board;
use App\Discovery\Duplicates;
use App\Discovery\FoundPosting;
use App\Discovery\Http;
use App\Models\AtsCompany;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http as HttpClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;
use Throwable;

/**
 * A job board host with one public board per company and no search across them (Greenhouse, Ashby, Lever, Workable,
 * Rippling).
 * The companies are AtsCompany rows: the shipped default list plus the owner's own. Each run reads the owner's
 * companies first, then the ones read longest ago, POOL at a time with a pause between batches, until TIME_BUDGET is
 * used up, so the whole list is read over several runs. A board that answers "not found" GONE_AFTER runs in a row is
 * marked gone.
 */
abstract class CompanyBoard implements Board
{
    /** Boards read at the same time. */
    public const POOL = 6;

    /** Seconds between batches. */
    public const PAUSE = 1;

    /** Seconds for one run; the queued job is killed at 300. */
    public const TIME_BUDGET = 150;

    /** Older postings are left out: company boards keep evergreen postings open for years. */
    public const MAX_AGE_DAYS = 60;

    public const GONE_AFTER = 3;

    /** @var list<string> the owner's must-have keywords for this run, for hosts that read details on demand */
    protected array $keywords = [];

    /** The public API address of one company's board. */
    abstract protected function endpoint(string $token): string;

    /**
     * @param  array<mixed>  $json  the board's answer: an object, or a list (Lever); BoardJson checks it
     * @return list<FoundPosting>
     */
    abstract protected function postings(array $json, AtsCompany $company): array;

    /** The board token in a board address or API address, or a bare token; null when it is neither. */
    abstract public static function tokenFromInput(string $input): ?string;

    /** The company's board as people see it. */
    abstract public function publicUrl(string $token): string;

    /**
     * The company's name as its board gives it, if it does.
     *
     * @param  array<mixed>  $json
     */
    protected function companyName(array $json): ?string
    {
        return null;
    }

    /**
     * Whether a board exists: 'ok' with the company's name when the board gives one and the titles of the jobs it
     * lists, 'missing' when the host says there is no such board, 'limited' when it refuses for too many requests,
     * 'unreachable' when it could not be asked.
     *
     * @return array{status: 'ok'|'missing'|'limited'|'unreachable', name: string|null, titles: list<string>}
     */
    public function probe(string $token): array
    {
        $response = Http::client()->get($this->endpoint($token));
        $json = $response->successful() ? $response->json() : null;
        $status = match (true) {
            $response->status() === 404 => 'missing',
            $response->status() === 429 => 'limited',
            is_array($json) => 'ok',
            default => 'unreachable',
        };
        if (! is_array($json) || $status !== 'ok') {
            return ['status' => $status, 'name' => null, 'titles' => []];
        }

        return ['status' => 'ok', 'name' => $this->companyName($json), 'titles' => $this->titles($json, $token)];
    }

    /**
     * The titles of the jobs a board lists, read without the owner's keywords so no job details are fetched.
     *
     * @param  array<mixed>  $json
     * @return list<string>
     */
    private function titles(array $json, string $token): array
    {
        $keywords = $this->keywords;
        $this->keywords = [];
        try {
            $company = new AtsCompany(['provider' => $this->key(), 'token' => $token, 'name' => $token]);

            return array_map(fn (FoundPosting $p) => $p->title, $this->postings($json, $company));
        } catch (Throwable) {
            return [];
        } finally {
            $this->keywords = $keywords;
        }
    }

    /**
     * The job on one company's board that $title names: the one whose title has the same words, else the one whose
     * title is related (Duplicates::related); null when there is none, more than one, or no such board; false when
     * the host limited or could not be asked. Details are read for that title only, where the host reads them on
     * demand.
     */
    public function find(string $token, string $title): FoundPosting|false|null
    {
        $keywords = $this->keywords;
        try {
            $response = Http::client()->get($this->endpoint($token));
            if ($response->status() === 404) {
                return null;
            }
            $json = $response->successful() ? $response->json() : null;
            if (! is_array($json)) {
                return false;
            }
            $this->keywords = [Duplicates::words($title)];
            $company = new AtsCompany(['provider' => $this->key(), 'token' => $token, 'name' => $token]);
            $postings = $this->postings($json, $company);
        } catch (Throwable $e) {
            Log::warning($this->name().": {$token} could not be read: {$e->getMessage()}");

            return false;
        } finally {
            $this->keywords = $keywords;
        }
        $words = Duplicates::words($title);
        $same = array_filter($postings, fn (FoundPosting $p) => Duplicates::words($p->title) === $words);
        $match = count($same) === 1
            ? $same : array_filter($postings, fn (FoundPosting $p) => Duplicates::related($p->title, $title));

        return count($match) === 1 ? array_values($match)[0] : null;
    }

    #[\Override]
    public function fetch(array $keywords, ?Closure $progress = null): array
    {
        $this->keywords = $keywords;
        if (config('services.ats.default_lists')) {
            AtsCompanies::syncDefaults($this->key());
        }
        $start = CarbonImmutable::now();
        $deadline = $start->addSeconds(self::TIME_BUDGET);
        $oldest = $start->subDays(self::MAX_AGE_DAYS);
        $due = AtsCompany::due($this->key())->get(); // a few thousand small rows at most, in reading order
        $total = $due->count();

        $found = [];
        $read = 0;
        $failed = 0;
        $done = 0;
        foreach ($due->chunk(self::POOL) as $batch) {
            if (CarbonImmutable::now()->gte($deadline)) {
                Log::info($this->name().': time budget used up after '.$done.' of '.$total.' companies');
                break;
            }
            if ($done > 0) {
                Sleep::for(self::PAUSE)->seconds();
            }
            $fraction = max($done / max(1, $total), $start->diffInSeconds(CarbonImmutable::now()) / self::TIME_BUDGET);
            $first = $batch->firstOrFail()->name; // chunk() never yields an empty batch
            $progress?->__invoke('Reading '.$first.' and others ('.$done.' of '.$total.' companies) · '
                .count($found).' postings so far', min(1, $fraction));

            $responses = HttpClient::pool(fn (Pool $pool) => $batch->map(
                fn (AtsCompany $c) => $pool->as((string) $c->id)->withUserAgent(Http::USER_AGENT)->acceptJson()
                    ->timeout(Http::TIMEOUT)->get($this->endpoint($c->token)),
            )->all());

            $limited = false;
            foreach ($batch as $company) {
                $done++;
                $response = $responses[(string) $company->id] ?? null;
                $postings = $this->read($company, $response);
                if ($postings === null) {
                    $failed++;
                    $limited = $limited || ($response instanceof Response && $response->status() === 429);

                    continue;
                }
                $read++;
                $found = [...$found, ...$this->recent($postings, $oldest)];
            }
            if ($limited) {
                Log::warning($this->name().': too many requests, stopping after '.$done.' companies');
                break;
            }
        }

        if ($read === 0 && $failed > 0) {
            throw new RuntimeException(
                $this->name().' could not be read ('.$failed.' boards failed); try again later.'
            );
        }

        return array_values($found);
    }

    /**
     * The postings not older than $oldest (or without a date), keyed by board and id.
     *
     * @param  list<FoundPosting>  $postings
     * @return array<string, FoundPosting>
     */
    private function recent(array $postings, CarbonImmutable $oldest): array
    {
        $recent = [];
        foreach ($postings as $p) {
            if ($p->postedAt === null || $p->postedAt->gte($oldest)) {
                $recent[$this->key().':'.$p->externalId] = $p;
            }
        }

        return $recent;
    }

    /**
     * One company's answer: its postings, [] for a board that is gone or empty, or null when it could not be read
     * (left unread, so the next run tries it first).
     *
     * @return list<FoundPosting>|null
     */
    private function read(AtsCompany $company, mixed $response): ?array
    {
        if (! $response instanceof Response) {
            Log::warning($this->name().": {$company->token} could not be reached");

            return null;
        }
        if ($response->status() === 404) {
            $misses = $company->misses + 1;
            $company->update(['misses' => $misses, 'last_fetched_at' => now(),
                'gone_at' => $misses >= self::GONE_AFTER ? now() : null]);

            return [];
        }
        if (! $response->successful() || ! is_array($response->json())) {
            Log::warning($this->name().": {$company->token} answered {$response->status()}");

            return null;
        }
        try {
            $postings = $this->postings($response->json(), $company);
        } catch (Throwable $e) {
            Log::warning($this->name().": {$company->token} could not be read: {$e->getMessage()}");

            return null;
        }
        $company->update(['misses' => 0, 'last_fetched_at' => now()]);

        return $postings;
    }
}
