<?php

namespace App\Ingest;

use Illuminate\Support\Facades\Http;
use Throwable;

class PageFetcher
{
    /** Below this a page is a login wall or a JavaScript shell, not a job description. */
    private const MIN_TEXT = 500;

    public function fetchText(string $url): ?string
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
        $text = self::htmlToText($response->body());

        return mb_strlen($text) < self::MIN_TEXT ? null : $text;
    }

    public static function htmlToText(string $html): string
    {
        $html = preg_replace('#<(script|style|noscript|svg)\b[^>]*>.*?</\1>#is', ' ', $html) ?? '';
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }
}
