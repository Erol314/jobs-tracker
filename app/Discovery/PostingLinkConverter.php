<?php

declare(strict_types=1);

namespace App\Discovery;

use League\HTMLToMarkdown\Converter\LinkConverter;
use League\HTMLToMarkdown\ElementInterface;

/**
 * Links in a posting: only web and mail addresses stay links. "[Apply](javascript:…)" or a link relative to a page we
 * did not keep is just its text: the page would drop it anyway, and Claude needn't read it. A link whose text is its
 * address is written as the bare address: the page links it anyway, and it reads better as text.
 */
final class PostingLinkConverter extends LinkConverter
{
    #[\Override]
    public function convert(ElementInterface $element): string
    {
        $href = trim($element->getAttribute('href'));
        if ($href !== '' && preg_match('/^(?:https?|mailto):/i', $href) !== 1) {
            return trim($element->getValue());
        }
        $markdown = parent::convert($element);

        return preg_match('#^<(https?://[^\s<>]+)>$#i', $markdown, $m) === 1 ? $m[1] : $markdown;
    }
}
