<?php

declare(strict_types=1);

use App\Discovery\Html;
use App\Enums\DescriptionFormat;
use App\Ingest\PageFetcher;
use App\Ingest\PostingText;

/*
 * The job page puts the rendered description in with v-html, and a posting is written by strangers. Whatever goes in,
 * out comes only text markup and http(s)/mailto links: no script, no event handlers, no images, no other schemes.
 */

const SAFE_TAGS = ['p', 'a', 'h2', 'h3', 'ul', 'ol', 'li', 'strong', 'em', 'code', 'pre', 'br', 'hr', 'blockquote'];
const SAFE_ATTRIBUTES = ['href', 'rel', 'target', 'title', 'start'];

function expectSafe(string $html): void
{
    expect($html)->not->toMatch('/<(script|img|svg|iframe|object|embed|form|input|style|math)\b/i');
    preg_match_all('/<([a-z0-9]+)((?:\s+[^>]*)?)\s*\/?>/i', $html, $tags, PREG_SET_ORDER);
    foreach ($tags as [, $tag, $attributes]) {
        expect(SAFE_TAGS)->toContain(strtolower($tag));
        preg_match_all('/([a-z-]+)="([^"]*)"/i', $attributes, $pairs, PREG_SET_ORDER);
        foreach ($pairs as [, $name, $value]) {
            expect(SAFE_ATTRIBUTES)->toContain(strtolower($name));
            if (strtolower($name) === 'href') {
                expect(html_entity_decode($value))->toMatch('#^(https?://|mailto:)#i');
            }
        }
    }
}

$htmlPayloads = [
    '<script>alert(1)</script>',
    '<img src=x onerror=alert(1)>',
    '<svg onload=alert(1)>',
    '<iframe src="javascript:alert(1)">',
    '<a href="javascript:alert(1)">x</a>',
    '<a href="JaVaScRiPt:alert(1)">x</a>',
    '<a href=" javascript:alert(1)">x</a>',
    '<a href="data:text/html,<script>alert(1)</script>">x</a>',
    '<a href="vbscript:msgbox(1)">x</a>',
    '<a href="https://x.test" onclick="alert(1)">x</a>',
    '<a href="https://x.test/&quot;onmouseover=&quot;alert(1)">x</a>',
    '<a href="https://x.test/a)b](javascript:alert(1)">x</a>',
    '<a href="https://x.test">x<img src=x onerror=alert(1)></a>',
    '<p style="background:url(javascript:alert(1))">x</p>',
    '<b>[x](javascript:alert(1))</b>',
    '<p>![t](https://tracker.test/p.gif)</p>',
    '<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>',
    '<p>&amp;lt;img src=x onerror=alert(1)&amp;gt;</p>',
    '<form action="https://x.test"><input name=a></form><object data="x.swf"></object><embed src=x>',
    '<math><mtext><table><mglyph><style><img src=x onerror=alert(1)>',
    '<noscript><p title="</noscript><img src=x onerror=alert(1)>">',
];

$textPayloads = [
    '[x](javascript:alert(1))',
    '![t](https://tracker.test/p.gif)',
    '<img src=x onerror=alert(1)>',
    '<javascript:alert(1)>',
    "[x]: javascript:alert(1)\n\n[x]",
    '<https://x.test" onclick="alert(1)>',
    '<a href="javascript:alert(1)">x</a>',
    'www.x.test/"onmouseover="alert(1)',
    "```\n<script>alert(1)</script>\n```",
];

it('renders board HTML safely', function (string $html) {
    expectSafe(PostingText::toHtml(Html::toMarkdown($html), DescriptionFormat::Markdown));
})->with($htmlPayloads);

it('renders pasted text safely, and Markdown it did not write itself', function (string $text) {
    expectSafe(PostingText::toHtml($text, DescriptionFormat::Text));
    expectSafe(PostingText::toHtml($text, DescriptionFormat::Markdown));
})->with([...$textPayloads, ...$htmlPayloads]);

it('renders a fetched page safely', function () {
    $posting = json_encode(['@type' => 'JobPosting', 'title' => '<img src=x onerror=alert(1)>[x](javascript:alert(1))',
        'hiringOrganization' => ['name' => '<script>alert(1)</script>'],
        'description' => str_repeat('<p>We build things.</p>', 30).'<img src=x onerror=alert(1)>']);

    expectSafe(PostingText::toHtml(
        PageFetcher::pageToMarkdown('<script type="application/ld+json">'.$posting.'</script>'),
        DescriptionFormat::Markdown,
    ));
});

it('shows an image as a link to it, so opening a job loads nothing from elsewhere', function () {
    expect(PostingText::toHtml('![logo](https://t.test/l.png) ![](https://t.test/p.gif)', DescriptionFormat::Markdown))
        ->toBe('<p><a rel="noopener noreferrer" target="_blank" href="https://t.test/l.png">logo</a> '
            .'<a rel="noopener noreferrer" target="_blank" href="https://t.test/p.gif">https://t.test/p.gif</a></p>');
});
