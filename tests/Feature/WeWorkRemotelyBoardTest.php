<?php

declare(strict_types=1);

use App\Discovery\Boards\WeWorkRemotely;
use App\Discovery\Discovery;
use App\Models\JobPosting;
use App\Models\Profile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/** One feed item, shaped like the real We Work Remotely RSS. */
function wwrItem(string $slug, string $title, string $country = '', string $region = 'Anywhere in the World'): string
{
    $url = "https://weworkremotely.com/remote-jobs/{$slug}";

    return <<<XML
        <item>
          <title>{$title}</title>
          <region>{$region}</region>
          <country>{$country}</country>
          <skills>Docker, PHP, and REST APIs</skills>
          <category>Back-End Programming</category>
          <description>&lt;p&gt;We build things.&lt;/p&gt;</description>
          <pubDate>Wed, 16 Dec 2026 18:35:56 +0000</pubDate>
          <guid>{$url}</guid>
          <link>{$url}?utm_source=rss</link>
        </item>
        XML;
}

/** @param  list<string>  $backEnd  @param  list<string>  $fullStack */
function fakeWwr(array $backEnd, array $fullStack = []): void
{
    $feed = fn (array $items) => Http::response(
        '<?xml version="1.0"?><rss version="2.0"><channel><title>WWR</title>'.implode('', $items).'</channel></rss>',
        200, ['Content-Type' => 'application/rss+xml'],
    );
    Http::fake([
        'weworkremotely.com/categories/remote-back-end-programming-jobs.rss' => $feed($backEnd),
        'weworkremotely.com/categories/remote-full-stack-programming-jobs.rss' => $feed($fullStack),
    ]);
}

beforeEach(function () {
    Queue::fake();
    Profile::current()->update([
        'residence_country' => 'RS', 'must_have_keywords' => ['php'], 'must_not_keywords' => [],
    ]);
});

it('reads the back-end and full-stack feeds', function () {
    fakeWwr([wwrItem('a', 'Acme : Senior PHP Engineer')], [wwrItem('b', 'Beta: Full-Stack Developer')]);

    [$a, $b] = (new WeWorkRemotely)->fetch([]);

    expect($a)->externalId->toBe('https://weworkremotely.com/remote-jobs/a')->url->toBe($a->externalId)
        ->company->toBe('Acme')->title->toBe('Senior PHP Engineer')->location->toBe('Remote, worldwide')
        ->allowedCountries->toBeNull()->workplace->toBe('remote')->description->toBe('We build things.')
        ->tags->toBe(['Back-End Programming', 'Docker', 'PHP', 'REST APIs'])
        ->and($a->postedAt->toIso8601String())->toBe('2026-12-16T18:35:56+00:00')
        ->and($b->company)->toBe('Beta');
});

it('reads the countries a job is limited to, from the flags list or else the region', function () {
    fakeWwr([
        wwrItem('a', 'A: Dev', '🇨🇦 Canada and 🇬🇧 United Kingdom of Great Britain and Northern Ireland'),
        wwrItem('b', 'B: Dev', '🇩🇪 Germany, 🇵🇱 Poland, and 🇦🇲 Armenia'),
        wwrItem('c', 'C: Dev', '', 'USA Only'),
        wwrItem('d', 'D: Dev', '', 'Europe Only'),
    ]);

    $where = array_map(fn ($p) => $p->allowedCountries, (new WeWorkRemotely)->fetch([]));

    expect($where)->toBe([
        ['Canada', 'United Kingdom of Great Britain and Northern Ireland'],
        ['Germany', 'Poland', 'Armenia'], ['USA'], ['Europe'],
    ]);
});

it('drops jobs limited to countries the owner cannot work from', function () {
    fakeWwr([wwrItem('a', 'A: PHP Developer', '🇺🇸 United States of America'), wwrItem('b', 'B: PHP Developer')]);

    $r = app(Discovery::class)->run(new WeWorkRemotely);

    expect($r)->toMatchArray(['found' => 2, 'added' => 1])
        ->and(JobPosting::sole())->company->name->toBe('B')
        ->and(JobPosting::sole()->source)->toBe('weworkremotely');
});

it('fails clearly when a feed is not RSS', function () {
    Http::fake(['weworkremotely.com/*' => Http::response('<html>Just a moment</html>', 200)]);

    expect(fn () => (new WeWorkRemotely)->fetch([]))->toThrow(RuntimeException::class, 'not an RSS feed');
});
