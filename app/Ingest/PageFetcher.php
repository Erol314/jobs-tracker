<?php

declare(strict_types=1);

namespace App\Ingest;

use App\Discovery\Html;
use fivefilters\Readability\ParseException;
use fivefilters\Readability\Readability;
use Illuminate\Support\Facades\Http;
use Throwable;

class PageFetcher
{
    /** Below this a page is a login wall or a JavaScript shell, not a job description. */
    private const MIN_TEXT = 500;

    /** A JobPosting description shorter than this is a teaser; the page itself says more. */
    private const MIN_STRUCTURED = 200;

    /** The job description on a page, as Markdown, or null when the page holds none. */
    public function fetchMarkdown(string $url): ?string
    {
        try {
            $response = Http::timeout(15)
                ->withUserAgent('Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36')
                ->get($url);
        } catch (Throwable) {
            return null;
        }
        if (! $response->successful()) {
            return null;
        }
        $text = self::pageToMarkdown($response->body(), $url);

        return mb_strlen($text) < self::MIN_TEXT ? null : $text;
    }

    /**
     * Career sites (Greenhouse, Lever, Workable, Personio, LinkedIn's public pages) describe the job for search engines
     * in a schema.org JobPosting: the description alone, without menus and footers. Otherwise the page's main content.
     */
    public static function pageToMarkdown(string $html, ?string $url = null): string
    {
        return self::structured($html) ?? self::mainContent($html, $url);
    }

    private static function structured(string $html): ?string
    {
        preg_match_all('#<script\b[^>]*type=["\']?application/ld\+json["\']?[^>]*>(.*?)</script>#is', $html, $scripts);
        foreach ($scripts[1] as $json) {
            $data = json_decode(trim($json), true)
                ?? json_decode(preg_replace('/[\x00-\x1F]+/', ' ', trim($json)) ?? '', true); // raw newlines in strings
            $job = is_array($data) ? self::findJobPosting($data) : null;
            if ($job === null) {
                continue;
            }
            $description = Html::toMarkdown(is_string($job['description'] ?? null) ? $job['description'] : '');
            if (mb_strlen($description) < self::MIN_STRUCTURED) {
                continue;
            }
            $facts = array_filter([self::name($job['hiringOrganization'] ?? null), self::location($job)], filled(...));
            $head = array_filter([
                is_string($job['title'] ?? null) ? '## '.Html::escape(trim(html_entity_decode($job['title']))) : null,
                $facts !== [] ? Html::escape(implode(' · ', $facts)) : null,
            ], filled(...));

            return implode("\n\n", [...$head, $description]);
        }

        return null;
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>|null
     */
    private static function findJobPosting(array $data): ?array
    {
        $type = $data['@type'] ?? null;
        if ($type === 'JobPosting' || (is_array($type) && in_array('JobPosting', $type, true))) {
            return $data;
        }
        foreach ($data as $value) { // a list of things, or an @graph
            if (is_array($value) && ($found = self::findJobPosting($value)) !== null) {
                return $found;
            }
        }

        return null;
    }

    private static function name(mixed $org): ?string
    {
        $name = is_array($org) ? ($org['name'] ?? null) : $org;

        return is_string($name) && trim($name) !== '' ? trim(html_entity_decode($name)) : null;
    }

    /** @param  array<mixed>  $job */
    private static function location(array $job): ?string
    {
        $places = [];
        $locations = $job['jobLocation'] ?? [];
        // one place, or a list of them
        $one = is_array($locations) && (isset($locations['address']) || isset($locations['@type']));
        foreach ($one ? [$locations] : (array) $locations as $place) {
            $address = is_array($place) ? ($place['address'] ?? null) : null;
            if (is_array($address)) {
                $country = $address['addressCountry'] ?? null;
                $places[] = implode(', ', array_filter([
                    $address['addressLocality'] ?? null,
                    is_array($country) ? ($country['name'] ?? null) : $country,
                ], fn ($v) => is_string($v) && trim($v) !== ''));
            }
        }
        $places = array_values(array_unique(array_filter($places, filled(...))));
        if (($job['jobLocationType'] ?? null) === 'TELECOMMUTE') {
            array_unshift($places, 'Remote');
        }

        return $places !== [] ? implode('; ', $places) : null;
    }

    /**
     * The page's main content, found by Readability (the algorithm of Firefox's Reader View): menus, sidebars, cookie
     * banners and footers left out, relative links made whole. A page with little text comes back whole.
     */
    private static function mainContent(string $html, ?string $url): string
    {
        $readability = $url === null ? new Readability : new Readability(fixRelativeURLs: true, originalURL: $url);
        try {
            $article = $readability->parse($html);
        } catch (ParseException) {
            return ''; // an empty page
        }
        if (! $article->hasContent()) {
            return '';
        }
        $title = trim($article->title);
        $content = Html::toMarkdown($article->content ?? '');

        return $title === '' || $content === '' ? $content : '## '.Html::escape($title)."\n\n".$content;
    }
}
