<?php

use App\Discovery\Boards\HackerNews;
use App\Discovery\Discovery;
use App\Discovery\FoundPosting;
use App\Models\JobPosting;
use App\Models\Profile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

/** @return array<string, mixed> one top-level comment of the thread */
function hnPost(int $id, string $firstLine, string $body = 'We use PHP and Go.'): array
{
    return ['id' => $id, 'text' => $firstLine.'<p>'.$body, 'created_at_i' => 1796140800, 'children' => []];
}

/** @param  list<array<string, mixed>>  $posts */
function fakeHn(array $posts): void
{
    Http::fake([
        'hn.algolia.com/api/v1/search_by_date*' => Http::response(['hits' => [
            ['objectID' => '2', 'title' => 'Ask HN: Who wants to be hired? (December 2026)'],
            ['objectID' => '1', 'title' => 'Ask HN: Who is hiring? (December 2026)'],
        ]]),
        'hn.algolia.com/api/v1/items/1' => Http::response(['id' => 1, 'children' => $posts]),
    ]);
}

beforeEach(function () {
    Queue::fake();
    Profile::current()->update([
        'residence_country' => 'RS', 'must_have_keywords' => ['php'], 'must_not_keywords' => [],
        'work_modes' => ['remote'],
    ]);
});

it('reads the newest Who is hiring thread, one posting per company post', function () {
    fakeHn([
        hnPost(11, 'Acme (YC W24) | Senior Backend Engineer | REMOTE (EU) | Full-time | $120k | https://acme.dev'),
    ]);

    $p = (new HackerNews)->fetch([])[0];

    expect($p)->externalId->toBe('11')->url->toBe('https://news.ycombinator.com/item?id=11')
        ->company->toBe('Acme')->title->toBe('Senior Backend Engineer')->location->toBe('REMOTE (EU)')
        ->workplace->toBe('remote')->allowedCountries->toBeNull()
        ->tags->toBe(['REMOTE (EU)', 'Full-time', '$120k'])
        ->and($p->description)->toContain('We use PHP and Go.')
        ->and($p->postedAt->timestamp)->toBe(1796140800);
    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'items/2'));
});

it('leaves out comments that are not job posts, and names posts without a role', function () {
    fakeHn([
        hnPost(1, 'Interesting to see how many companies have an AI angle this month.'),
        hnPost(2, 'APPLICATIONS CLOSED'),
        hnPost(3, 'Shepherd (Series B) | ONSITE | San Francisco, CA'),
        hnPost(4, 'Runway – Remote (see below) – Full-time'),
        ['id' => 5, 'text' => null, 'children' => []],
    ]);

    $found = (new HackerNews)->fetch([]);

    expect(array_map(fn ($p) => [$p->company, $p->title, $p->location, $p->workplace], $found))->toBe([
        ['Shepherd', 'Open roles', 'ONSITE · San Francisco, CA', 'onsite'],
        ['Runway', 'Open roles', 'Remote (see below)', 'remote'],
    ]);
});

it('stores posts with a keyword, and keeps on-site ones out for an owner who works remotely', function () {
    fakeHn([
        hnPost(1, 'Acme | PHP Developer | REMOTE'),
        hnPost(2, 'Beta | PHP Developer | ONSITE | Berlin'),
        hnPost(3, 'Gamma | Designer | REMOTE', 'Figma.'),
    ]);

    $r = app(Discovery::class)->run(new HackerNews);

    expect($r)->toMatchArray(['found' => 3, 'matched' => 2, 'added' => 1])
        ->and(JobPosting::sole())->source->toBe('hackernews')->title->toBe('PHP Developer');
});

it('fails clearly when there is no hiring thread', function () {
    Http::fake(['hn.algolia.com/*' => Http::response(['hits' => []])]);

    expect(fn () => (new HackerNews)->fetch([]))->toThrow(RuntimeException::class, 'No “Who is hiring?” thread');
});

it('leaves out a post whose JSON does not fit', function () {
    $warnings = [];
    Log::listen(function (MessageLogged $e) use (&$warnings) {
        $warnings[] = $e->message;
    });
    fakeHn([
        hnPost(11, 'Acme | PHP Developer | Remote'), [...hnPost(12, 'Beta | PHP Developer | Remote'), 'id' => 'x'],
    ]);

    expect(array_map(fn (FoundPosting $p) => $p->externalId, (new HackerNews)->fetch([])))->toBe(['11'])
        ->and($warnings)->toHaveCount(1)
        ->and($warnings[0])->toStartWith('HN: Who is hiring?: posting 1 left out: id: ');
});
