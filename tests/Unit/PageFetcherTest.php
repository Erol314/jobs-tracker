<?php

declare(strict_types=1);

use App\Ingest\PageFetcher;

it('keeps only the main content of a page, as Markdown', function () {
    $html = '<html><head><title>Senior PHP Developer</title><script>alert("x")</script></head><body>'
        .'<header><nav><a href="/">Home</a> <a href="/jobs">Careers</a></nav></header>'
        .'<div class="cookie-banner">We use cookies. <button>Accept</button></div>'
        .'<aside class="sidebar"><h3>Similar jobs</h3><ul><li><a href="/j/2">Vue Developer</a></li></ul></aside>'
        .'<div class="content"><h1>Senior PHP Developer</h1>'
        .'<p>'.str_repeat('We build Laravel and Vue products for logistics customers across Europe. ', 8).'</p>'
        .'<h2>What you will do</h2><ul><li>Build APIs</li><li>Review code</li></ul>'
        .'<p>'.str_repeat('You will work with a small team that ships every week. ', 5).'</p>'
        .'<a href="/apply/1">Apply now</a></div>'
        .'<footer>© Acme · <a href="/privacy">Privacy</a></footer></body></html>';

    $markdown = PageFetcher::pageToMarkdown($html, 'https://jobs.example.test/senior-php');

    expect($markdown)->toStartWith("## Senior PHP Developer\n\nWe build Laravel and Vue products")
        ->toContain("## What you will do\n\n- Build APIs\n- Review code")
        ->toContain('[Apply now](https://jobs.example.test/apply/1)')
        ->not->toContain('Careers')->not->toContain('cookies')->not->toContain('Similar jobs')
        ->not->toContain('Privacy')->not->toContain('alert');
});

it('prefers the JobPosting a career page gives search engines', function () {
    $posting = json_encode(['@context' => 'https://schema.org', '@graph' => [
        ['@type' => 'Organization', 'name' => 'Acme'],
        [
            '@type' => 'JobPosting',
            'title' => 'Senior PHP Developer',
            'hiringOrganization' => ['@type' => 'Organization', 'name' => 'Acme'],
            'jobLocationType' => 'TELECOMMUTE',
            'jobLocation' => [
                '@type' => 'Place', 'address' => ['addressLocality' => 'Belgrade', 'addressCountry' => 'RS'],
            ],
            'description' => '&lt;p&gt;'.str_repeat('We build Laravel products. ', 10).'&lt;/p&gt;'
                .'&lt;ul&gt;&lt;li&gt;PHP 8&lt;/li&gt;&lt;/ul&gt;',
        ],
    ]]);
    $html = '<html><head><script type="application/ld+json">'.$posting.'</script></head>'
        .'<body><nav>Menu</nav><p>Cookie banner</p></body></html>';

    $markdown = PageFetcher::pageToMarkdown($html);

    expect($markdown)
        ->toStartWith("## Senior PHP Developer\n\nAcme · Remote; Belgrade, RS\n\nWe build Laravel products.")
        ->toEndWith("\n\n- PHP 8")
        ->not->toContain('Cookie banner');
});

it('falls back to the page when the JobPosting is only a teaser', function () {
    $html = '<html><head><script type="application/ld+json">'
        .'{"@type":"JobPosting","title":"X","description":"Short."}</script></head>'
        .'<body><main><p>The full description.</p></main></body></html>';

    expect(PageFetcher::pageToMarkdown($html))->toBe('The full description.');
});
