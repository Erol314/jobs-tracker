<?php

namespace App\Discovery\Boards;

use App\Discovery\AtsLocation;
use App\Discovery\Countries;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Ingest\PostingText;
use App\Models\AtsCompany;
use Carbon\CarbonImmutable;

/**
 * Ashby: each company's public job board (api.ashbyhq.com posting API), with structured workplace and address.
 *
 * @phpstan-import-type Parsed from AtsLocation
 */
class Ashby extends CompanyBoard
{
    private const WORKPLACES = ['Remote' => 'remote', 'Hybrid' => 'hybrid', 'OnSite' => 'onsite'];

    public function key(): string
    {
        return 'ashby';
    }

    public function name(): string
    {
        return 'Ashby';
    }

    public function homepage(): string
    {
        return 'https://www.ashbyhq.com';
    }

    protected function endpoint(string $token): string
    {
        return 'https://api.ashbyhq.com/posting-api/job-board/'.rawurlencode($token);
    }

    public function publicUrl(string $token): string
    {
        return 'https://jobs.ashbyhq.com/'.rawurlencode($token);
    }

    public static function tokenFromInput(string $input): ?string
    {
        $input = trim($input);
        if (preg_match('/^[A-Za-z0-9._-]+$/', $input)) {
            return $input;
        }
        $url = parse_url(str_contains($input, '://') ? $input : 'https://'.$input);
        $host = strtolower($url['host'] ?? '');
        $path = array_map('rawurldecode', array_values(array_filter(explode('/', $url['path'] ?? ''))));

        $token = match ($host) {
            'jobs.ashbyhq.com' => $path[0] ?? null,
            'api.ashbyhq.com' => ($path[0] ?? '') === 'posting-api' && ($path[1] ?? '') === 'job-board'
                ? ($path[2] ?? null) : null,
            default => null,
        };

        return is_string($token) && preg_match('/^[A-Za-z0-9._ -]+$/', $token) ? $token : null;
    }

    protected function postings(array $json, AtsCompany $company): array
    {
        $postings = [];
        foreach ($json['jobs'] ?? [] as $j) {
            if (($j['isListed'] ?? true) === false) {
                continue;
            }
            $locations = [[$j['location'] ?? '', $j['address'] ?? null]];
            foreach ($j['secondaryLocations'] ?? [] as $s) {
                $locations[] = [$s['location'] ?? '', $s['address'] ?? null];
            }
            $parsed = $this->places($locations, $j);

            $postings[] = new FoundPosting(
                externalId: (string) $j['id'],
                url: $j['jobUrl'],
                title: $j['title'],
                company: $company->name,
                location: implode('; ', array_filter(array_column($locations, 0))) ?: null,
                description: Html::toMarkdown((string) ($j['descriptionHtml'] ?? ''))
                    ?: PostingText::plainToMarkdown((string) ($j['descriptionPlain'] ?? '')),
                postedAt: isset($j['publishedAt']) ? CarbonImmutable::parse($j['publishedAt'])->utc() : null,
                tags: array_values(array_filter([$j['department'] ?? null, $j['employmentType'] ?? null])),
                allowedCountries: AtsLocation::allowedCountries($parsed),
                workplace: $parsed['workplace'],
                places: $parsed['places'],
            );
        }

        return $postings;
    }

    /**
     * Each location's text read by AtsLocation, with the country from its structured address when the text has none.
     * The workplace comes from workplaceType, else isRemote, else the text.
     *
     * @param  list<array{0: string, 1: mixed}>  $locations  text and address of each location
     * @param  array<string, mixed>  $j
     * @return Parsed
     */
    private function places(array $locations, array $j): array
    {
        $places = [];
        $regions = [];
        $fromText = 'onsite';
        foreach ($locations as [$text, $address]) {
            $parsed = AtsLocation::parse($text);
            $fromText = $parsed['workplace'] === 'onsite' ? $fromText : $parsed['workplace'];
            $named = is_array($address) ? (string) ($address['postalAddress']['addressCountry'] ?? '') : '';
            $code = $named === '' ? null : Countries::code($named);
            array_push($regions, ...$parsed['regions'], ...($named !== '' && $code === null
                ? AtsLocation::parse($named)['regions'] : []));

            $found = $parsed['places'] ?: ($code ? [['city' => null, 'country' => $code]] : []);
            foreach ($found as $place) {
                $place['country'] ??= $code;
                if (! in_array($place, $places, true)) {
                    $places[] = $place;
                }
            }
        }
        $workplace = self::WORKPLACES[$j['workplaceType'] ?? ''] ?? (($j['isRemote'] ?? false) ? 'remote' : $fromText);

        return ['workplace' => $workplace, 'places' => $places, 'regions' => array_values(array_unique($regions))];
    }
}
