<?php

declare(strict_types=1);

use App\Enums\DescriptionFormat;
use App\Ingest\PostingText;

it('guesses headings and lists in plain text', function () {
    $text = "About the Company\nWe are a small team building archiving software for public institutions in Europe.\n"
        ."Key Responsibilities\n\n- Develop features\n\n- Build *APIs*\n\nRequirements:\n• PHP 8\n• Laravel\n"
        ."Hours: 37.5 per week\nRemote";

    expect(PostingText::plainToMarkdown($text))->toBe(implode("\n\n", [
        '### About the Company',
        'We are a small team building archiving software for public institutions in Europe.',
        '### Key Responsibilities',
        "- Develop features\n- Build \\*APIs\\*",
        '### Requirements',
        "- PHP 8\n- Laravel",
        "Hours: 37.5 per week\nRemote",
    ]));
});

it('does not take a sentence or a closing line for a heading', function () {
    expect(PostingText::plainToMarkdown("We are hiring.\nJoin us today\n\nThanks"))
        ->toBe("We are hiring.\nJoin us today\n\nThanks");
});

it('renders safe html, with links opening in a new tab', function () {
    $markdown = "## Role\n\nSee https://acme.test and <script>alert(1)</script> [x](javascript:alert(1))";
    $html = PostingText::toHtml($markdown, DescriptionFormat::Markdown);

    expect($html)->toContain('<h2>Role</h2>')
        ->toContain('<a rel="noopener noreferrer" target="_blank" href="https://acme.test">https://acme.test</a>')
        ->toContain('&lt;script&gt;')
        ->not->toContain('<script>')
        ->not->toContain('javascript:');
});

it('formats plain text when shown, keeping its line breaks', function () {
    expect(PostingText::toHtml("Line one\nLine <b>two</b>", DescriptionFormat::Text))
        ->toBe("<p>Line one<br>\nLine &lt;b&gt;two&lt;/b&gt;</p>");
});
