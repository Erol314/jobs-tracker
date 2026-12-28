<?php

namespace App\Discovery;

use Illuminate\Support\Str;
use League\HTMLToMarkdown\HtmlConverter;

/**
 * HTML job descriptions to Markdown: headings, bold, lists and links survive, so the job page can show the posting
 * the way the company laid it out, while Claude and the search still read plain text with a little punctuation.
 * league/html-to-markdown does the conversion; the rules after it are about how job postings are written.
 */
final class Html
{
    /** Bullet characters people type instead of making a real list. */
    public const BULLETS = '•·▪●◦‣∙⁃○■□➢➤►▸✓✔';

    public static function toMarkdown(?string $html): string
    {
        $html = trim((string) $html);
        if (str_contains($html, '&lt;')) {
            $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'); // some feeds escape their HTML
        }
        if ($html === '') {
            return '';
        }

        return self::tidy(self::converter()->convert($html));
    }

    private static function converter(): HtmlConverter
    {
        static $converter;
        if ($converter === null) {
            $converter = new HtmlConverter([
                'header_style' => 'atx',
                'hard_break' => true, // a <br> in a posting is meant
                'list_item_style' => '-',
                'strip_tags' => true, // unknown tags keep their text
                'remove_nodes' => 'script style noscript svg iframe head form button img object embed',
                'use_autolinks' => true,
                'strip_placeholder_links' => true,
            ]);
            $converter->getEnvironment()->addConverter(new LayoutTableConverter);
        }

        return $converter;
    }

    /** The posting-specific rules, on the Markdown, outside code blocks. */
    private static function tidy(string $markdown): string
    {
        // Plain characters for Claude and the search; the page escapes any "<" again when it renders.
        $markdown = str_replace(
            ["\u{00A0}", '&lt;', '&gt;', '&quot;', '&#039;', '&#39;', '&amp;'],
            [' ', '<', '>', '"', "'", "'", '&'],
            $markdown,
        );
        // "snake_case" stays as written: an underscore inside a word is not emphasis anyway.
        $markdown = preg_replace('/(?<=[\p{L}\p{N}])\\\\_(?=[\p{L}\p{N}])/u', '_', $markdown) ?? $markdown;
        // "<https://…>" as a bare address: the page links it anyway, and it reads better as text.
        $markdown = preg_replace('#<(https?://[^\s<>]+)>#i', '$1', $markdown) ?? $markdown;
        $blocks = Str::of($markdown)->trim()->split('/\n{2,}/')->all();
        $out = [];
        $fenced = false;
        foreach ($blocks as $block) {
            if ($fenced || str_starts_with(ltrim($block), '```')) {
                $out[] = $block;
                $fenced = (substr_count($block, '```') % 2 === 1) !== $fenced;

                continue;
            }
            // A paragraph that is only bold text is a heading in all but name: "**What you will do:**".
            if (preg_match('/^\*\*([^*\n]+?):?\*\*:?$/u', $block, $m) === 1 && mb_strlen($m[1]) <= 80) {
                $out[] = '### '.trim($m[1]);

                continue;
            }
            $lines = [];
            foreach (explode("\n", $block) as $line) {
                $line = rtrim($line);
                if (preg_match('/^\s*(?:-|\d+\.)$/', $line) === 1) {
                    continue; // an empty list item
                }
                $line = preg_replace('/^#{1,2} /', '## ', $line) ?? $line; // two heading levels are enough
                $line = preg_replace('/^#{3,6} /', '### ', $line) ?? $line;
                $line = preg_replace('/^(\s*(?:-|\d+\.) +)['.self::BULLETS.']\s*/u', '$1', $line) ?? $line;
                $lines[] = self::safeLineStart($line);
            }
            $out[] = implode("\n", $lines);
        }

        return trim(self::withoutUnsafeLinks(implode("\n\n", array_filter($out, fn ($b) => trim($b) !== ''))));
    }

    /** "[Apply](javascript:…)" keeps its text: the page drops such links anyway, and Claude needn't read them. */
    private static function withoutUnsafeLinks(string $markdown): string
    {
        return preg_replace(
            '/(?<!\\\\)\[((?:\\\\.|[^\]\\\\])*)\]\((?!https?:|mailto:)(?:\\\\.|\([^()]*\)|[^()\\\\])*\)/i',
            '$1',
            $markdown,
        ) ?? $markdown;
    }

    /** A typed bullet becomes a list item; a line that would read as a Markdown heading or quote is escaped. */
    public static function safeLineStart(string $line): string
    {
        $line = preg_replace('/^['.self::BULLETS.']\s*/u', '- ', $line) ?? $line;

        return preg_replace('/^(=+\s*$|-{3,}\s*$)/', '\\\\$1', $line) ?? $line;
    }

    /** Text that Markdown would read as formatting, escaped: for text that doesn't come from HTML. */
    public static function escape(string $text): string
    {
        $text = preg_replace('/([\\\\`*\[\]])/', '\\\\$1', $text) ?? $text;
        $text = preg_replace('/^(#{1,6}(?=\s|$)|>)/', '\\\\$1', $text) ?? $text;

        return preg_replace('/(?<![\p{L}\p{N}])_|_(?![\p{L}\p{N}])/u', '\\_', $text) ?? $text;
    }
}
