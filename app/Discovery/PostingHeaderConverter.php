<?php

declare(strict_types=1);

namespace App\Discovery;

use League\HTMLToMarkdown\Converter\HeaderConverter;
use League\HTMLToMarkdown\ElementInterface;

/**
 * Two heading levels are enough for a posting: h1 and h2 become "##", h3 to h6 become "###". The heading is its first
 * line with text: "<h4><br>Your tasks</h4>" is "### Your tasks", and lines after a <br> follow it as text, as some
 * postings put whole paragraphs in a heading. An empty one goes.
 */
final class PostingHeaderConverter extends HeaderConverter
{
    #[\Override]
    public function convert(ElementInterface $element): string
    {
        // Since 5.2.11 the library keeps a <br> inside a heading as HTML, as a new line would end the heading.
        $lines = array_values(array_filter(
            array_map(trim(...), explode("\n", str_replace('<br>', "\n", $element->getValue()))),
            fn ($line) => ! Html::isBlank($line),
        ));
        if ($lines === []) {
            return "\n";
        }
        $level = (int) substr($element->getTagName(), 1, 1) <= 2 ? 2 : 3;
        // A run of "#" at the end would be read as the heading's closing sequence and dropped (as the library does).
        $heading = preg_replace('~(?:^|(?<=[ \t]))(?=#++\s*+\z)~', '\\\\', $lines[0]) ?? $lines[0];
        $rest = array_slice($lines, 1);

        return str_repeat('#', $level).' '.$heading."\n\n".($rest !== [] ? implode("\n", $rest)."\n\n" : '');
    }
}
