<?php

use App\Ingest\PageFetcher;

it('extracts readable text from html', function () {
    $html = '<html><head><script>alert("x")</script><style>p{}</style></head><body><p>Hello &amp; welcome</p>'
        .'<noscript>Enable JS</noscript><svg><text>icon</text></svg><p>'.str_repeat('Laravel role. ', 50).'</p></body></html>';

    $text = PageFetcher::htmlToText($html);

    expect($text)->toStartWith('Hello & welcome Laravel role.')
        ->not->toContain('alert')->not->toContain('Enable JS')->not->toContain('icon');
});
