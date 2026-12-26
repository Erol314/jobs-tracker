<?php

namespace App\Discovery\Boards;

use App\Discovery\AtsLocation;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Models\AtsCompany;
use Carbon\CarbonImmutable;

/** Greenhouse: each company's public job board (boards-api.greenhouse.io), with the full description. */
class Greenhouse extends CompanyBoard
{
    public function key(): string
    {
        return 'greenhouse';
    }

    public function name(): string
    {
        return 'Greenhouse';
    }

    public function homepage(): string
    {
        return 'https://www.greenhouse.com/job-board';
    }

    protected function endpoint(string $token): string
    {
        return 'https://boards-api.greenhouse.io/v1/boards/'.rawurlencode($token).'/jobs?content=true';
    }

    public function publicUrl(string $token): string
    {
        return 'https://job-boards.greenhouse.io/'.rawurlencode($token);
    }

    protected function companyName(array $json): ?string
    {
        $name = $json['jobs'][0]['company_name'] ?? null;

        return is_string($name) && trim($name) !== '' ? trim($name) : null;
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
        parse_str($url['query'] ?? '', $query);

        $token = match (true) {
            $host === 'boards-api.greenhouse.io' => ($path[0] ?? '') === 'v1' && ($path[1] ?? '') === 'boards'
                ? ($path[2] ?? null) : null,
            in_array($host, ['boards.greenhouse.io', 'job-boards.greenhouse.io'], true) => ($path[0] ?? '') === 'embed'
                ? ($query['for'] ?? null) : ($path[0] ?? null),
            default => null,
        };

        return is_string($token) && preg_match('/^[A-Za-z0-9._-]+$/', $token) ? $token : null;
    }

    protected function postings(array $json, AtsCompany $company): array
    {
        $postings = [];
        foreach ($json['jobs'] ?? [] as $j) {
            $location = trim((string) ($j['location']['name'] ?? ''));
            $parsed = $location !== ''
                ? AtsLocation::parse($location)
                : AtsLocation::parse(...array_map(fn (array $o) => (string) ($o['name'] ?? ''), $j['offices'] ?? []));
            $published = $j['first_published'] ?? $j['updated_at'] ?? null;

            $postings[] = new FoundPosting(
                externalId: (string) $j['id'],
                url: $j['absolute_url'],
                title: $j['title'],
                company: ($j['company_name'] ?? null) ?: $company->name,
                location: $location ?: null,
                description: Html::toText(html_entity_decode((string) ($j['content'] ?? ''), ENT_QUOTES | ENT_HTML5)),
                postedAt: $published ? CarbonImmutable::parse($published)->utc() : null,
                tags: array_values(array_filter(array_column($j['departments'] ?? [], 'name'))),
                allowedCountries: AtsLocation::allowedCountries($parsed),
                workplace: $parsed['workplace'],
                places: $parsed['places'],
            );
        }

        return $postings;
    }
}
