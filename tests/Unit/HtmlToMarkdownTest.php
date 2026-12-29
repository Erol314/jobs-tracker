<?php

declare(strict_types=1);

use App\Discovery\Html;

it('keeps headings, bold, links and lists', function () {
    $html = '<h2>About us</h2><p>We build <b>great</b> things, see <a href="https://acme.test/jobs">our jobs</a>.</p>'
        .'<h4>Stack</h4><ul><li><p>PHP</p></li><li>Vue<ul><li>Nuxt</li></ul></li></ul>'
        .'<ol start="3"><li>three</li><li>four</li></ol>';

    expect(Html::toMarkdown($html))->toBe(implode("\n\n", [
        '## About us',
        'We build **great** things, see [our jobs](https://acme.test/jobs).',
        '### Stack',
        "- PHP\n- Vue\n    - Nuxt",
        "3. three\n4. four",
    ]));
});

it('turns a paragraph that is only bold text into a heading, but not inside a list', function () {
    expect(Html::toMarkdown('<p><strong>What you will do:</strong></p><ul><li><strong>Remote</strong></li></ul>'))
        ->toBe("### What you will do\n\n- **Remote**");
});

it('makes typed bullets a list and keeps line breaks', function () {
    expect(Html::toMarkdown('<p>• PHP<br>• Vue</p><p>Line one<br>Line two</p>'))
        ->toBe("- PHP\n- Vue\n\nLine one\nLine two");
});

it('escapes text that Markdown would read as formatting', function () {
    expect(Html::toMarkdown('<p>5 * 3 = 15, [draft], snake_case stays, _this_ does not</p><p># not a heading</p>'))
        ->toBe("5 \\* 3 = 15, \\[draft\\], snake_case stays, \\_this\\_ does not\n\n\\# not a heading");
});

it('drops scripts, unsafe links and empty markup, and reads escaped html', function () {
    expect(Html::toMarkdown('&lt;p&gt;PHP &amp;amp; Laravel&lt;/p&gt;'))->toBe('PHP & Laravel')
        ->and(Html::toMarkdown('<p><a href="javascript:alert(1)">Apply</a></p><script>x()</script>'
            .'<p> </p><ul><li></li></ul>'))
        ->toBe('Apply')
        ->and(Html::toMarkdown('<a href="https://acme.test">https://acme.test</a>'))->toBe('https://acme.test')
        ->and(Html::toMarkdown(''))->toBe('');
});

it('reads a layout table row by row', function () {
    expect(Html::toMarkdown('<table><tr><th>Salary</th><td>€50k</td></tr><tr><td>Remote</td><td>Yes</td></tr></table>'))
        ->toBe("Salary · €50k\n\nRemote · Yes");
});

it('makes the first line of a heading the heading, and drops empty ones and empty list items', function () {
    expect(Html::toMarkdown('<h2><br><strong>About you</strong></h2><h4>&nbsp;</h4><h3>Note<br>Read it all.</h3>'
        .'<ul><li>PHP</li><li>&nbsp;</li><li>• Vue</li></ul>'))
        ->toBe("## **About you**\n\n### Note\n\nRead it all.\n\n- PHP\n- Vue");
});

it('keeps web and mail links, and only the text of any other', function () {
    expect(Html::toMarkdown('<p><a href="/apply">Apply</a>, <a href="#top">top</a>, '
        .'<a href="mailto:jobs@acme.test">mail us</a>, <a href="https://acme.test/a b">our page</a></p>'))
        ->toBe('Apply, top, [mail us](mailto:jobs@acme.test), [our page](https://acme.test/a%20b)');
});
