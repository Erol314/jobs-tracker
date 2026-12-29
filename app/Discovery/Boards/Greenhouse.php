<?php

declare(strict_types=1);

namespace App\Discovery\Boards;

use App\Discovery\AtsLocation;
use App\Discovery\BoardJson;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Discovery\Http;
use App\Discovery\Json\GreenhouseJob;
use App\Discovery\Keywords;
use App\Models\AtsCompany;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Greenhouse: each company's public job board (boards-api.greenhouse.io). The board is read without descriptions,
 * about 16 times less data; only a job with a must-have keyword in its title is then read in full (description,
 * departments, offices). A job that mentions a keyword only in its description is never seen here: on a board that
 * returns every trade it would be a passing mention anyway (see KeywordSearch).
 */
class Greenhouse extends CompanyBoard
{
    #[\Override]
    public function key(): string
    {
        return 'greenhouse';
    }

    #[\Override]
    public function name(): string
    {
        return 'Greenhouse';
    }

    #[\Override]
    public function homepage(): string
    {
        return 'https://www.greenhouse.com/job-board';
    }

    #[\Override]
    protected function endpoint(string $token): string
    {
        return 'https://boards-api.greenhouse.io/v1/boards/'.rawurlencode($token).'/jobs';
    }

    /** One job in full: description, departments and offices. */
    private function jobEndpoint(string $token, string $id): string
    {
        return $this->endpoint($token).'/'.rawurlencode($id);
    }

    #[\Override]
    public function publicUrl(string $token): string
    {
        return 'https://job-boards.greenhouse.io/'.rawurlencode($token);
    }

    #[\Override]
    protected function companyName(array $json): ?string
    {
        $first = data_get($json, 'jobs.0');
        $job = $first === null ? null : BoardJson::one($this->name(), GreenhouseJob::class, $first);
        $name = trim($job->companyName ?? '');

        return $name !== '' ? $name : null;
    }

    #[\Override]
    public static function tokenFromInput(string $input): ?string
    {
        $input = trim($input);
        if (preg_match('/^[A-Za-z0-9._-]+$/', $input) === 1) {
            return $input;
        }
        $url = parse_url(str_contains($input, '://') ? $input : 'https://'.$input);
        $host = strtolower($url['host'] ?? '');
        $path = array_values(array_filter(explode('/', $url['path'] ?? ''), filled(...)));
        parse_str($url['query'] ?? '', $query);

        $token = match (true) {
            $host === 'boards-api.greenhouse.io' => ($path[0] ?? '') === 'v1' && ($path[1] ?? '') === 'boards'
                ? ($path[2] ?? null) : null,
            in_array($host, ['boards.greenhouse.io', 'job-boards.greenhouse.io'], true) => ($path[0] ?? '') === 'embed'
                ? ($query['for'] ?? null) : ($path[0] ?? null),
            default => null,
        };

        return is_string($token) && preg_match('/^[A-Za-z0-9._-]+$/', $token) === 1 ? $token : null;
    }

    #[\Override]
    protected function postings(array $json, AtsCompany $company): array
    {
        $oldest = CarbonImmutable::now()->subDays(self::MAX_AGE_DAYS);
        $postings = [];
        foreach (BoardJson::items($this->name(), GreenhouseJob::class, $json['jobs'] ?? null) as $j) {
            $published = $j->published();
            $recent = $published === null || CarbonImmutable::parse($published)->gte($oldest);
            if ($recent && Keywords::mentionsAny($j->title, $this->keywords)) {
                $j = $this->full($company, (string) $j->id);
                if ($j === null) {
                    continue;
                }
            }
            $location = trim($j->location['name'] ?? '');
            $parsed = $location !== ''
                ? AtsLocation::parse($location)
                : AtsLocation::parse(...array_map(fn (array $o) => $o['name'] ?? '', $j->offices));
            $published = $j->published();
            $postings[] = new FoundPosting(
                externalId: (string) $j->id,
                url: $j->absoluteUrl,
                title: $j->title,
                company: filled($j->companyName) ? $j->companyName : $company->name,
                location: Text::orNull($location),
                description: Html::toMarkdown(html_entity_decode($j->content ?? '', ENT_QUOTES | ENT_HTML5)),
                postedAt: $published !== null ? CarbonImmutable::parse($published)->utc() : null,
                tags: array_values(
                    array_filter(array_map(fn (array $d) => $d['name'] ?? null, $j->departments), filled(...)),
                ),
                allowedCountries: AtsLocation::allowedCountries($parsed),
                workplace: $parsed['workplace'],
                places: $parsed['places'],
            );
        }

        return $postings;
    }

    /**
     * A job read in full, or null when it could not be: it is left out, and found again when the company is next
     * read.
     */
    private function full(AtsCompany $company, string $id): ?GreenhouseJob
    {
        try {
            $response = Http::client()->get($this->jobEndpoint($company->token, $id));
            $json = $response->successful() ? $response->json() : null;
        } catch (Throwable) {
            $json = null;
        }
        $job = $json === null ? null : BoardJson::one($this->name(), GreenhouseJob::class, $json);
        if ($job === null) {
            Log::warning("Greenhouse: job {$id} of {$company->token} could not be read");
        }

        return $job;
    }
}
