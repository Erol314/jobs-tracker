<?php

declare(strict_types=1);

namespace App\Discovery\Boards;

use App\Discovery\AtsLocation;
use App\Discovery\BoardJson;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Discovery\Http;
use App\Discovery\Json\WorkableJob;
use App\Discovery\Json\WorkableModesPage;
use App\Discovery\Keywords;
use App\Models\AtsCompany;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Workable: each company's public job board (apply.workable.com widget API), every job with its description in one
 * request. That answer only says whether a job is remote, so for a company with a non-remote job whose title holds a
 * keyword, the newer jobs API is asked for remote / hybrid / on-site; without it such a job's work mode stays unknown.
 *
 * @phpstan-import-type Parsed from AtsLocation
 * @phpstan-import-type Place from AtsLocation
 */
class Workable extends CompanyBoard
{
    private const WORKPLACES = ['remote' => 'remote', 'hybrid' => 'hybrid', 'on_site' => 'onsite'];

    /** Pages of the jobs API read for one company's work modes. */
    private const MAX_MODE_PAGES = 5;

    #[\Override]
    public function key(): string
    {
        return 'workable';
    }

    #[\Override]
    public function name(): string
    {
        return 'Workable';
    }

    #[\Override]
    public function homepage(): string
    {
        return 'https://www.workable.com';
    }

    #[\Override]
    protected function endpoint(string $token): string
    {
        return 'https://apply.workable.com/api/v1/widget/accounts/'.rawurlencode($token).'?details=true';
    }

    #[\Override]
    public function publicUrl(string $token): string
    {
        return 'https://apply.workable.com/'.rawurlencode($token).'/';
    }

    #[\Override]
    protected function companyName(array $json): ?string
    {
        $name = $json['name'] ?? null;

        return is_string($name) && trim($name) !== '' ? trim($name) : null;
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

        $token = match (true) {
            $host === 'apply.workable.com' => match ($path[0] ?? null) {
                'api' => ($path[1] ?? '') === 'v1' && ($path[2] ?? '') === 'widget' && ($path[3] ?? '') === 'accounts'
                    ? ($path[4] ?? null) : null,
                'j' => null, // a job's short link does not name the company
                default => $path[0] ?? null,
            },
            str_ends_with($host, '.workable.com')
                && ! in_array($host, ['www.workable.com', 'jobs.workable.com'], true) => strstr($host, '.', true),
            default => null,
        };

        return is_string($token) && preg_match('/^[A-Za-z0-9._-]+$/', $token) === 1 ? $token : null;
    }

    #[\Override]
    protected function postings(array $json, AtsCompany $company): array
    {
        $jobs = BoardJson::items($this->name(), WorkableJob::class, $json['jobs'] ?? null);
        $modes = $this->needsModes($jobs) ? $this->workModes($company->token) : null;

        $postings = [];
        foreach ($jobs as $j) {
            $shortcode = $j->shortcode;
            [$texts, $places] = $this->locations($j);
            $workplace = $j->telecommuting ? 'remote' : ($modes[$shortcode] ?? null);
            /** @var Parsed $parsed */
            $parsed = ['workplace' => $workplace ?? 'onsite', 'places' => $places, 'regions' => []];

            $postings[] = new FoundPosting(
                externalId: $shortcode,
                url: $j->url ?? $j->shortlink ?? 'https://apply.workable.com/j/'.$shortcode,
                title: $j->title,
                company: $company->name,
                location: Text::orNull(implode('; ', array_filter($texts, filled(...)))),
                description: Html::toMarkdown($j->description ?? ''),
                postedAt: filled($date = $j->publishedOn ?? $j->createdAt)
                    ? CarbonImmutable::parse($date, 'UTC') : null,
                tags: array_values(array_unique(array_filter([$j->department, $j->employmentType], filled(...)))),
                allowedCountries: AtsLocation::allowedCountries($parsed),
                workplace: $workplace,
                places: $places,
            );
        }

        return $postings;
    }

    /**
     * Whether a job could be hybrid or onsite: the work mode is only in a second API, read when a job not marked
     * remote matches a keyword.
     *
     * @param  list<WorkableJob>  $jobs
     */
    private function needsModes(array $jobs): bool
    {
        foreach ($jobs as $j) {
            if (! $j->telecommuting && Keywords::mentionsAny($j->title, $this->keywords)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A job's visible locations as text ("Belgrade, Serbia") and as places. A place takes the two-letter country
     * code when Workable gives one, otherwise it is read from the text.
     *
     * @return array{list<string>, list<Place>}
     */
    private function locations(WorkableJob $j): array
    {
        $places = [];
        $texts = [];
        foreach ($j->locations() as $l) {
            if ($l['hidden'] ?? false) {
                continue;
            }
            $texts[] = implode(', ', array_unique(array_filter([$l['city'] ?? null, $l['region'] ?? null,
                $l['country'] ?? null], filled(...))));
            $countryCode = $l['countryCode'] ?? '';
            $code = strlen($countryCode) === 2 ? strtoupper($countryCode) : null;
            $place = $code !== null
                ? ['city' => filled($l['city'] ?? null) ? $l['city'] : null, 'country' => $code]
                : (AtsLocation::parse(end($texts))['places'][0] ?? null);
            if ($place !== null && ! in_array($place, $places, true)) {
                $places[] = $place;
            }
        }

        return [$texts, $places];
    }

    /**
     * Each job's work mode by shortcode, from the jobs API; empty when it could not be read, so those jobs keep an
     * unknown work mode.
     *
     * @return array<string, 'remote'|'hybrid'|'onsite'>
     */
    private function workModes(string $token): array
    {
        $modes = [];
        $body = [];
        try {
            for ($page = 0; $page < self::MAX_MODE_PAGES; $page++) {
                $json = Http::client()->post(
                    'https://apply.workable.com/api/v3/accounts/'.rawurlencode($token).'/jobs', $body,
                )->json();
                $answer = BoardJson::one($this->name(), WorkableModesPage::class, $json);
                foreach ($answer->results ?? [] as $r) {
                    $mode = self::WORKPLACES[$r['workplace'] ?? ''] ?? null;
                    if ($mode !== null && isset($r['shortcode'])) {
                        $modes[$r['shortcode']] = $mode;
                    }
                }
                if ($answer === null || blank($answer->nextPage)) {
                    break;
                }
                $body = ['token' => $answer->nextPage];
            }
        } catch (Throwable $e) {
            Log::warning("Workable: work modes of {$token} could not be read: {$e->getMessage()}");
        }

        return $modes;
    }
}
