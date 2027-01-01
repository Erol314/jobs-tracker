<?php

declare(strict_types=1);

namespace App\Discovery\Boards;

use App\Discovery\AtsLocation;
use App\Discovery\BoardJson;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Discovery\Http;
use App\Discovery\Json\RipplingItem;
use App\Discovery\Json\RipplingJob;
use App\Discovery\Keywords;
use App\Models\AtsCompany;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Rippling: each company's public job board (api.rippling.com ATS board API). The list gives only titles and one
 * location, so the description, all locations and the date are read from each job's own address, for jobs whose
 * title holds a keyword (all jobs when there are none), at most MAX_DETAILS a company. The others come back without a
 * description and are left out by the keyword filter.
 */
class Rippling extends CompanyBoard
{
    /** Jobs of one company whose details are read in one run. */
    public const MAX_DETAILS = 15;

    private const API = 'https://api.rippling.com/platform/api/ats/v1/board/';

    #[\Override]
    public function key(): string
    {
        return 'rippling';
    }

    #[\Override]
    public function name(): string
    {
        return 'Rippling';
    }

    #[\Override]
    public function homepage(): string
    {
        return 'https://www.rippling.com/recruiting';
    }

    #[\Override]
    protected function endpoint(string $token): string
    {
        return self::API.rawurlencode($token).'/jobs';
    }

    #[\Override]
    public function publicUrl(string $token): string
    {
        return 'https://ats.rippling.com/'.rawurlencode($token).'/jobs';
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
        $jobs = array_search('jobs', $path, true);

        $token = match ($host) {
            // ats.rippling.com/<slug>/jobs[/<uuid>], also after a language ("en-GB")
            'ats.rippling.com' => is_int($jobs) && $jobs > 0 ? ($path[$jobs - 1] ?? null) : null,
            'api.rippling.com' => ($path[4] ?? '') === 'board' ? ($path[5] ?? null) : null,
            default => null,
        };

        return is_string($token) && preg_match('/^[A-Za-z0-9._-]+$/', $token) === 1 ? $token : null;
    }

    #[\Override]
    protected function postings(array $json, AtsCompany $company): array
    {
        $postings = [];
        $details = 0;
        foreach (BoardJson::items($this->name(), RipplingItem::class, $json) as $item) {
            $wanted = $this->keywords === [] || Keywords::mentionsAny($item->name, $this->keywords);
            $job = $wanted && $details++ < self::MAX_DETAILS ? $this->details($company->token, $item) : null;
            $postings[] = $this->posting($item, $job, $company);
        }

        return $postings;
    }

    private function details(string $token, RipplingItem $item): ?RipplingJob
    {
        $response = Http::client()->get($this->endpoint($token).'/'.rawurlencode($item->uuid));
        if (! $response->successful()) {
            Log::warning("Rippling: {$token} job {$item->uuid} answered {$response->status()}");

            return null;
        }

        return BoardJson::one($this->name(), RipplingJob::class, $response->json());
    }

    private function posting(RipplingItem $item, ?RipplingJob $job, AtsCompany $company): FoundPosting
    {
        $locations = $job !== null && $job->workLocations !== []
            ? $job->workLocations
            : array_filter([$item->workLocation['label'] ?? null], filled(...));
        $locations = array_values(array_filter($locations, filled(...)));
        $parsed = AtsLocation::parse(...$locations);
        $html = ($job->description['role'] ?? '').($job->description['company'] ?? '');

        return new FoundPosting(
            externalId: $item->uuid,
            url: $item->url,
            title: $item->name,
            company: $company->name,
            location: Text::orNull(implode('; ', $locations)),
            description: $html !== '' ? Html::toMarkdown($html) : '',
            postedAt: filled($job?->createdOn) ? CarbonImmutable::parse($job->createdOn) : null,
            tags: array_values(array_unique(array_filter([$job->department['name'] ?? null,
                $job->employmentType['id'] ?? null], filled(...)))),
            allowedCountries: AtsLocation::allowedCountries($parsed),
            workplace: $parsed['workplace'],
            places: $parsed['places'],
        );
    }
}
