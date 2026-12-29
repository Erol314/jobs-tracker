<?php

declare(strict_types=1);

namespace App\Discovery\Boards;

use App\Discovery\AtsLocation;
use App\Discovery\BoardJson;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Discovery\Json\LeverPosting;
use App\Models\AtsCompany;
use App\Support\Text;
use Carbon\CarbonImmutable;

/**
 * Lever: each company's public job board (api.lever.co postings API), with a structured workplace and country.
 * A board on Lever's EU host (jobs.eu.lever.co) is stored with the token "eu:<name>": only that host knows it.
 *
 * @phpstan-import-type Parsed from AtsLocation
 */
class Lever extends CompanyBoard
{
    private const WORKPLACES = ['remote' => 'remote', 'hybrid' => 'hybrid', 'onsite' => 'onsite',
        'on-site' => 'onsite'];

    #[\Override]
    public function key(): string
    {
        return 'lever';
    }

    #[\Override]
    public function name(): string
    {
        return 'Lever';
    }

    #[\Override]
    public function homepage(): string
    {
        return 'https://www.lever.co';
    }

    private const EU = 'eu:';

    #[\Override]
    protected function endpoint(string $token): string
    {
        [$host, $name] = $this->split($token);

        return "https://api.{$host}/v0/postings/".rawurlencode($name).'?mode=json';
    }

    #[\Override]
    public function publicUrl(string $token): string
    {
        [$host, $name] = $this->split($token);

        return "https://jobs.{$host}/".rawurlencode($name);
    }

    /** @return array{0: string, 1: string} the host (without "api." or "jobs.") and the company's name on it */
    private function split(string $token): array
    {
        return str_starts_with($token, self::EU)
            ? ['eu.lever.co', substr($token, strlen(self::EU))]
            : ['lever.co', $token];
    }

    #[\Override]
    public static function tokenFromInput(string $input): ?string
    {
        $input = trim($input);
        if (preg_match('/^(eu:)?[A-Za-z0-9._-]+$/', $input) === 1) {
            return $input;
        }
        $url = parse_url(str_contains($input, '://') ? $input : 'https://'.$input);
        $host = strtolower($url['host'] ?? '');
        $path = array_values(array_filter(explode('/', $url['path'] ?? ''), filled(...)));

        $token = match ($host) {
            'jobs.lever.co', 'jobs.eu.lever.co' => $path[0] ?? null,
            'api.lever.co', 'api.eu.lever.co' => ($path[0] ?? '') === 'v0' && ($path[1] ?? '') === 'postings'
                ? ($path[2] ?? null) : null,
            default => null,
        };
        if (! is_string($token) || preg_match('/^[A-Za-z0-9._-]+$/', $token) !== 1) {
            return null;
        }

        return str_contains($host, '.eu.') ? self::EU.$token : $token;
    }

    #[\Override]
    protected function postings(array $json, AtsCompany $company): array
    {
        $postings = [];
        foreach (BoardJson::items($this->name(), LeverPosting::class, $json) as $j) {
            $categories = $j->categories;
            $locations = array_values(array_filter($categories['allLocations'] ?? [], filled(...)));
            if ($locations === []) {
                $locations = array_filter([$categories['location'] ?? ''], filled(...));
            }
            $parsed = $this->places($locations, $j);

            $postings[] = new FoundPosting(
                externalId: $j->id,
                url: $j->hostedUrl,
                title: $j->text,
                company: $company->name,
                location: Text::orNull(implode('; ', $locations)),
                description: Html::toMarkdown($this->descriptionHtml($j)),
                postedAt: $j->createdAt !== null ? CarbonImmutable::createFromTimestampMs($j->createdAt)->utc() : null,
                tags: array_values(array_unique(array_filter([
                    $categories['department'] ?? null, $categories['team'] ?? null, $categories['commitment'] ?? null,
                ], filled(...)))),
                allowedCountries: AtsLocation::allowedCountries($parsed),
                workplace: $parsed['workplace'],
                places: $parsed['places'],
            );
        }

        return $postings;
    }

    /**
     * The location texts read by AtsLocation. A one-location posting takes its country from the structured country
     * code when the text names no country and no region ("Remote, EU" comes with the code of one EU country).
     * The workplace comes from workplaceType, else the text.
     *
     * @param  list<string>  $locations
     * @return Parsed
     */
    private function places(array $locations, LeverPosting $j): array
    {
        $parsed = AtsLocation::parse(...$locations);
        $code = $j->country !== null && strlen($j->country) === 2 ? strtoupper($j->country) : null;
        if ($code !== null && count($locations) <= 1 && $parsed['regions'] === []) {
            $parsed['places'] = $parsed['places'] === []
                ? [['city' => null, 'country' => $code]]
                : array_map(fn (array $p) => ['city' => $p['city'], 'country' => $p['country'] ?? $code],
                    $parsed['places']);
        }
        $parsed['workplace'] = self::WORKPLACES[$j->workplaceType ?? ''] ?? $parsed['workplace'];

        return $parsed;
    }

    /**
     * The whole posting as HTML: the description, then each list under its heading, then the closing text.
     */
    private function descriptionHtml(LeverPosting $j): string
    {
        $html = $j->description ?? '';
        foreach ($j->lists as $list) {
            $html .= '<h3>'.e($list['text'] ?? '').'</h3><ul>'.($list['content'] ?? '').'</ul>';
        }

        return $html.($j->additional ?? '');
    }
}
