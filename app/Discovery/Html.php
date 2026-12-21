<?php

namespace App\Discovery;

/** HTML job descriptions to readable plain text, keeping paragraphs and list items. */
final class Html
{
    public static function toText(?string $html): string
    {
        $html = (string) $html;
        if (str_contains($html, '&lt;')) {
            $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'); // some feeds escape their HTML
        }
        $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $html) ?? '';
        $html = preg_replace('#<li\b[^>]*>#i', "\n- ", $html) ?? '';
        $html = preg_replace('#<br\s*/?>|</(p|div|ul|ol|h[1-6]|tr)>#i', "\n", $html) ?? '';
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', $text) ?? '';
        $text = preg_replace('/ *\n */', "\n", $text) ?? '';

        return trim(preg_replace('/\n{3,}/', "\n\n", $text) ?? '');
    }
}
