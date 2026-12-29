<?php

declare(strict_types=1);

namespace App\Discovery;

use League\HTMLToMarkdown\Converter\ListItemConverter;
use League\HTMLToMarkdown\ElementInterface;

/** A list item without text is left out, and a bullet typed at its start goes: "<li>• PHP</li>" is "- PHP". */
final class PostingListItemConverter extends ListItemConverter
{
    #[\Override]
    public function convert(ElementInterface $element): string
    {
        if (Html::isBlank($element->getValue())) {
            return '';
        }

        return preg_replace('/^(\n?(?:-|\d+\.) +)['.Html::BULLETS.']\s*/u', '$1', parent::convert($element), 1) ?? '';
    }
}
