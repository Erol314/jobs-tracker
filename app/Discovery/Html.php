<?php

declare(strict_types=1);

namespace App\Discovery;

use Illuminate\Support\Str;
use League\HTMLToMarkdown\HtmlConverter;

/**
 * HTML job descriptions to Markdown: headings, bold, lists and links survive, so the job page can show the posting
 * the way the company laid it out, while Claude and the search still read plain text with a little punctuation.
 * league/html-to-markdown does the conversion, with our own converters for posting tables, headings, list items and
 * links (see converter()); tidy() then applies the rules that are about the text's layout, not about any HTML tag.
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
            foreach ([
                new LayoutTableConverter, new PostingHeaderConverter, new PostingListItemConverter,
                new PostingLinkConverter,
            ] as $posting) {
                $converter->getEnvironment()->addConverter($posting);
            }
        }

        return $converter;
    }

    /**
     * The rules about how the text is laid out, whatever the HTML around it, outside code blocks: plain characters,
     * bold-only lines as headings, and typed bullets and setext underlines at the start of a line.
     */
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
        $blocks = Str::of($markdown)->trim()->split('/\n{2,}/')->all();
        $out = [];
        $fenced = false;
        foreach ($blocks as $block) {
            if ($fenced || str_starts_with(ltrim($block), '```')) {
                $out[] = $block;
                $fenced = (substr_count($block, '```') % 2 === 1) !== $fenced;

                continue;
            }
            // A paragraph that is only bold text is a heading in all but name: "**What you will do:**". Postings put
            // it in a <p>, between <br>s or straight in the body, so this reads the Markdown, not the HTML.
            if (preg_match('/^\*\*([^*\n]+?):?\*\*:?$/u', $block, $m) === 1 && mb_strlen($m[1]) <= 80) {
                $out[] = '### '.trim($m[1]);

                continue;
            }
            $out[] = implode("\n", array_map(fn ($line) => self::safeLineStart(rtrim($line)), explode("\n", $block)));
        }

        return trim(implode("\n\n", array_filter($out, fn ($b) => trim($b) !== '')));
    }

    /** Whether converted HTML holds no text: whitespace and no-break spaces only. */
    public static function isBlank(string $markdown): bool
    {
        return preg_match('/^[\s\x{00A0}]*$/u', $markdown) === 1;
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
