<?php

declare(strict_types=1);

namespace App\Ingest;

use App\Discovery\Html;
use App\Enums\DescriptionFormat;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Inline\Text;

/** A job description as the job page shows it: formatted, safe HTML from the stored Markdown or plain text. */
final class PostingText
{
    /** A line this short, with no full stop, that introduces a list or a long paragraph reads as a heading. */
    private const HEADING_MAX = 70;

    private const LONG_LINE = 80;

    public static function toHtml(string $text, DescriptionFormat $format): string
    {
        $markdown = $format === DescriptionFormat::Markdown ? $text : self::plainToMarkdown($text);

        return trim((string) self::converter()->convert($markdown));
    }

    /**
     * Plain text (pasted by hand, or saved before descriptions were kept as Markdown) to Markdown, by guessing:
     * typed bullets and numbers become lists, the empty lines between items go, and short lines that introduce a
     * list or a paragraph become headings. The stored text is not changed; this only decides how it is shown.
     */
    public static function plainToMarkdown(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);
        $lines = array_map(fn ($l) => trim(preg_replace('/[ \t]+/u', ' ', $l) ?? $l), explode("\n", $text));

        $parsed = array_map(self::classify(...), $lines);
        $blocks = [];
        $current = null; // [kind, lines]
        foreach ($parsed as $i => [$kind, $line]) {
            if ($kind === 'blank') {
                if (($current[0] ?? null) === 'text') {
                    self::close($blocks, $current); // a list carries on past empty lines between its items
                }

                continue;
            }
            if ($kind === 'text' && self::isHeading($line, self::nextLine($parsed, $i))) {
                self::close($blocks, $current);
                $blocks[] = '### '.Html::escape(rtrim($line, ' :'));

                continue;
            }
            $block = $kind === 'item' ? 'list' : 'text';
            if ($current !== null && $current[0] !== $block) {
                self::close($blocks, $current);
            }
            $current ??= [$block, []];
            $current[1][] = $block === 'list' ? $line : Html::safeLineStart(Html::escape($line));
        }
        self::close($blocks, $current);

        return implode("\n\n", $blocks);
    }

    /**
     * What a line is: blank, a list item (a typed bullet or number, turned into Markdown) or text.
     *
     * @return array{0: 'blank'|'item'|'text', 1: string}
     */
    private static function classify(string $line): array
    {
        if ($line === '') {
            return ['blank', ''];
        }
        if (preg_match('/^(?:[-*+–—]\s+|['.Html::BULLETS.']\s*)(\S.*)$/u', $line, $m) === 1) {
            return ['item', '- '.Html::escape($m[1])];
        }
        if (preg_match('/^(\d{1,2})[.)]\s+(\S.*)$/u', $line, $m) === 1) {
            return ['item', $m[1].'. '.Html::escape($m[2])];
        }

        return ['text', $line];
    }

    /**
     * @param  list<string>  $blocks
     * @param  array{0: string, 1: list<string>}|null  $current  the paragraph or list being collected
     *
     * @param-out null $current
     */
    private static function close(array &$blocks, ?array &$current): void
    {
        if ($current !== null) {
            $blocks[] = implode("\n", $current[1]);
            $current = null;
        }
    }

    /** @param  array{0: string, 1: string}|null  $next */
    private static function isHeading(string $line, ?array $next): bool
    {
        if (mb_strlen($line) > self::HEADING_MAX || $next === null || preg_match('/^\p{L}/u', $line) !== 1
            || preg_match('/[.,;!?]$|:\s+\S/u', $line) === 1 || str_contains($line, '://')
            || str_word_count($line) > 9) {
            return false;
        }
        $shouting = mb_strtoupper($line) === $line && preg_match('/\p{L}{3}/u', $line) === 1;

        return str_ends_with($line, ':') || $shouting || $next[0] === 'item' || mb_strlen($next[1]) >= self::LONG_LINE;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $parsed
     * @return array{0: string, 1: string}|null
     */
    private static function nextLine(array $parsed, int $i): ?array
    {
        foreach (array_slice($parsed, $i + 1) as $line) {
            if ($line[0] !== 'blank') {
                return $line;
            }
        }

        return null;
    }

    /**
     * A posting never shows a picture: an image would load from someone else's server when the job is opened (a
     * tracking pixel). The converters escape image syntax already; this holds even for Markdown they didn't write.
     */
    private static function imagesToLinks(DocumentParsedEvent $event): void
    {
        $images = [];
        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof Image) {
                $images[] = $node;
            }
        }
        foreach ($images as $image) {
            $link = new Link($image->getUrl(), null, $image->getTitle());
            foreach ($image->children() as $child) {
                $link->appendChild($child);
            }
            if ($link->firstChild() === null) {
                $link->appendChild(new Text($image->getUrl()));
            }
            $image->replaceWith($link);
        }
    }

    private static function converter(): MarkdownConverter
    {
        static $converter;

        return $converter ??= (function () {
            $environment = new Environment([
                'html_input' => 'escape', // a posting never adds markup of its own
                'allow_unsafe_links' => false,
                'max_nesting_level' => 20,
                'renderer' => ['soft_break' => "<br>\n"], // a line break in a posting is meant
                'external_link' => [
                    'internal_hosts' => [], 'open_in_new_window' => true,
                    'noopener' => 'external', 'noreferrer' => 'external',
                ],
            ]);
            $environment->addExtension(new CommonMarkCoreExtension);
            $environment->addExtension(new AutolinkExtension);
            $environment->addExtension(new ExternalLinkExtension);
            // Before the external-link pass, so the new links get their target and rel too.
            $environment->addEventListener(DocumentParsedEvent::class, self::imagesToLinks(...), 10);

            return new MarkdownConverter($environment);
        })();
    }
}
