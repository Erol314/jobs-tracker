<?php

namespace App\Discovery\Boards;

use App\Discovery\AtsLocation;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Discovery\Http;
use App\Discovery\Keywords;
use App\Models\AtsCompany;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Workable: each company's public job board (apply.workable.com widget API), every job with its description in one
 * request. That answer only says whether a job is remote, so for a company with a non-remote job whose title holds a
 * keyword, the newer jobs API is asked for remote / hybrid / on-site; without it such a job's work mode stays unknown.
 *
 * @phpstan-import-type Parsed from AtsLocation
 */
class Workable extends CompanyBoard
{
    private const WORKPLACES = ['remote' => 'remote', 'hybrid' => 'hybrid', 'on_site' => 'onsite'];

    /** Pages of the jobs API read for one company's work modes. */
    private const MAX_MODE_PAGES = 5;

    public function key(): string
    {
        return 'workable';
    }

    public function name(): string
    {
        return 'Workable';
    }

    public function homepage(): string
    {
        return 'https://www.workable.com';
    }

    protected function endpoint(string $token): string
    {
        return 'https://apply.workable.com/api/v1/widget/accounts/'.rawurlencode($token).'?details=true';
    }

    public function publicUrl(string $token): string
    {
        return 'https://apply.workable.com/'.rawurlencode($token).'/';
    }

    protected function companyName(array $json): ?string
    {
        $name = trim((string) ($json['name'] ?? ''));

        return $name === '' ? null : $name;
    }

    public static function tokenFromInput(string $input): ?string
    {
        $input = trim($input);
        if (preg_match('/^[A-Za-z0-9._-]+$/', $input)) {
            return $input;
        }
        $url = parse_url(str_contains($input, '://') ? $input : 'https://'.$input);
        $host = strtolower($url['host'] ?? '');
        $path = array_values(array_filter(explode('/', $url['path'] ?? '')));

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

        return is_string($token) && preg_match('/^[A-Za-z0-9._-]+$/', $token) ? $token : null;
    }

    protected function postings(array $json, AtsCompany $company): array
    {
        $jobs = $json['jobs'] ?? [];
        $modes = null;
        foreach ($jobs as $j) {
            $title = (string) ($j['title'] ?? '');
            if (! ($j['telecommuting'] ?? false) && Keywords::mentionsAny($title, $this->keywords)) {
                $modes = $this->workModes($company->token);
                break;
            }
        }

        $postings = [];
        foreach ($jobs as $j) {
            $shortcode = (string) $j['shortcode'];
            $places = [];
            $texts = [];
            foreach ($j['locations'] ?? [['city' => $j['city'] ?? null, 'countryCode' => null,
                'country' => $j['country'] ?? null, 'region' => $j['state'] ?? null]] as $l) {
                if ($l['hidden'] ?? false) {
                    continue;
                }
                $texts[] = implode(', ', array_unique(array_filter([$l['city'] ?? null, $l['region'] ?? null,
                    $l['country'] ?? null])));
                $code = is_string($l['countryCode'] ?? null) && strlen($l['countryCode']) === 2
                    ? strtoupper($l['countryCode']) : null;
                $place = $code !== null
                    ? ['city' => ($l['city'] ?? null) ?: null, 'country' => $code]
                    : (AtsLocation::parse((string) end($texts))['places'][0] ?? null);
                if ($place !== null && ! in_array($place, $places, true)) {
                    $places[] = $place;
                }
            }
            $workplace = ($j['telecommuting'] ?? false) ? 'remote' : ($modes[$shortcode] ?? null);
            /** @var Parsed $parsed */
            $parsed = ['workplace' => $workplace ?? 'onsite', 'places' => $places, 'regions' => []];

            $postings[] = new FoundPosting(
                externalId: $shortcode,
                url: (string) ($j['url'] ?? $j['shortlink'] ?? 'https://apply.workable.com/j/'.$shortcode),
                title: $j['title'],
                company: $company->name,
                location: implode('; ', array_filter($texts)) ?: null,
                description: Html::toMarkdown((string) ($j['description'] ?? '')),
                postedAt: ($date = $j['published_on'] ?? $j['created_at'] ?? null)
                    ? CarbonImmutable::parse($date, 'UTC') : null,
                tags: array_values(array_unique(array_filter([
                    $j['department'] ?? null, $j['employment_type'] ?? null,
                ]))),
                allowedCountries: AtsLocation::allowedCountries($parsed),
                workplace: $workplace,
                places: $places,
            );
        }

        return $postings;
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
                foreach (is_array($json) ? $json['results'] ?? [] : [] as $r) {
                    $mode = self::WORKPLACES[$r['workplace'] ?? ''] ?? null;
                    if ($mode !== null && isset($r['shortcode'])) {
                        $modes[(string) $r['shortcode']] = $mode;
                    }
                }
                if (! is_array($json) || empty($json['nextPage'])) {
                    break;
                }
                $body = ['token' => $json['nextPage']];
            }
        } catch (Throwable $e) {
            Log::warning("Workable: work modes of {$token} could not be read: {$e->getMessage()}");
        }

        return $modes;
    }
}
