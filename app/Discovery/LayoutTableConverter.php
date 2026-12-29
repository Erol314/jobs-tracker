<?php

declare(strict_types=1);

namespace App\Discovery;

use League\HTMLToMarkdown\Converter\ConverterInterface;
use League\HTMLToMarkdown\ElementInterface;

/**
 * Job ads use tables for layout ("Salary | €50k"), not for data: each row becomes one line, its cells separated by
 * " · ", instead of a Markdown table the job page would not draw.
 */
final class LayoutTableConverter implements ConverterInterface
{
    private const CELL_END = "\u{1F}";

    #[\Override]
    public function convert(ElementInterface $element): string
    {
        $value = $element->getValue();

        return match ($element->getTagName()) {
            'td', 'th' => trim(preg_replace('/\s*\n\s*/', ' ', $value) ?? $value).self::CELL_END,
            'tr' => self::row($value),
            'table' => "\n\n".trim($value)."\n\n",
            default => $value, // thead, tbody, tfoot
        };
    }

    private static function row(string $cells): string
    {
        $cells = array_filter(array_map('trim', explode(self::CELL_END, $cells)), fn ($c) => $c !== '');

        return $cells === [] ? '' : implode(' · ', $cells)."\n\n";
    }

    /** @return list<string> */
    #[\Override]
    public function getSupportedTags(): array
    {
        return ['table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th'];
    }
}
