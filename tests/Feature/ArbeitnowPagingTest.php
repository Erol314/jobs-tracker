<?php

declare(strict_types=1);

use App\Discovery\Boards\Arbeitnow;
use App\Discovery\Discovery;
use App\Discovery\FoundPosting;
use App\Models\JobBoard;
use App\Models\JobPosting;
use App\Models\Profile;
use App\Models\SeenPosting;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

/** @return array<string, mixed> one Arbeitnow job, posted $daysAgo days ago */
function arbeitnowJob(int $n, string $title = 'Nurse', int $daysAgo = 1): array
{
    return [
        'slug' => "job-{$n}", 'url' => "https://www.arbeitnow.com/jobs/companies/c{$n}/job-{$n}", 'title' => $title,
        'company_name' => "Co {$n}", 'location' => 'Berlin', 'remote' => false, 'description' => '<p>Work.</p>',
        'created_at' => now()->subDays($daysAgo)->timestamp, 'tags' => [], 'job_types' => [],
    ];
}

/** @return list<array<string, mixed>> $count jobs numbered from $from */
function arbeitnowPage(int $from, int $count = 5, int $daysAgo = 1): array
{
    return array_map(fn (int $n) => arbeitnowJob($n, daysAgo: $daysAgo), range($from, $from + $count - 1));
}

/**
 * @param  array<int, list<array<string, mixed>>|string>  $pages  page number => jobs (a string: a broken answer);
 *                                                                links.next points on while pages follow
 */
function fakeArbeitnowPages(array $pages): void
{
    Http::swap(new Factory); // a fresh fake: Laravel answers with the first stub that matches
    Http::fake(['www.arbeitnow.com/*' => function (Request $request) use ($pages) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);
        $page = (int) ($q['page'] ?? 1);
        $next = isset($pages[$page + 1]) ? 'https://www.arbeitnow.com/api/job-board-api?page='.($page + 1) : null;

        return Http::response(['data' => $pages[$page] ?? [], 'links' => ['next' => $next]]);
    }]);
}

beforeEach(function () {
    Queue::fake();
    Sleep::fake(syncWithCarbon: true);
    Profile::current()->update([
        'residence_country' => 'RS', 'must_have_keywords' => ['php'], 'must_not_keywords' => [],
    ]);
});

it('reads Arbeitnow page by page, pausing between pages, and shows how many pages it read', function () {
    fakeArbeitnowPages([1 => arbeitnowPage(1), 2 => arbeitnowPage(6), 3 => [arbeitnowJob(11, 'PHP Developer')]]);

    $r = app(Discovery::class)->run(new Arbeitnow);

    expect($r)->toBe(['found' => 11, 'matched' => 1, 'added' => 1, 'pages' => 3])
        ->and(JobBoard::for('arbeitnow')->last_pages)->toBe(3)
        ->and(JobPosting::sole()->title)->toBe('PHP Developer');
    Http::assertSent(fn (Request $req) => str_ends_with($req->url(), 'job-board-api?page=3'));
    Sleep::assertSleptTimes(2);
});

it('stops reading Arbeitnow at a page that earlier runs saw completely', function () {
    fakeArbeitnowPages([1 => arbeitnowPage(1), 2 => arbeitnowPage(6)]);
    app(Discovery::class)->run(new Arbeitnow);
    expect(SeenPosting::where('board', 'arbeitnow')->count())->toBe(10);

    // A day later: two new jobs on page 1, one more hidden on page 2 (the pages are not strictly by date).
    fakeArbeitnowPages([
        1 => [arbeitnowJob(20, 'PHP Developer'), arbeitnowJob(21), ...arbeitnowPage(1, 3)],
        2 => [arbeitnowJob(22, 'Senior PHP Engineer'), ...arbeitnowPage(4, 4)],
        3 => arbeitnowPage(8, 3),
        4 => arbeitnowPage(30),
    ]);
    $r = app(Discovery::class)->run(new Arbeitnow);

    expect($r['pages'])->toBe(3)->and($r['added'])->toBe(2);
    Http::assertNotSent(fn (Request $req) => str_ends_with($req->url(), 'page=4'));
});

it('stops reading Arbeitnow at a page of old jobs, and at the page limit', function () {
    $old = Arbeitnow::MAX_AGE_DAYS + 2;
    fakeArbeitnowPages([1 => arbeitnowPage(1), 2 => arbeitnowPage(6, daysAgo: $old), 3 => arbeitnowPage(11)]);
    expect((new Arbeitnow)->fetchPages(fn () => false)['pages'])->toBe(2);

    fakeArbeitnowPages(array_combine(range(1, 30), array_map(fn (int $p) => arbeitnowPage($p * 10), range(1, 30))));
    $read = (new Arbeitnow)->fetchPages(fn () => false);
    expect($read['pages'])->toBe(Arbeitnow::MAX_PAGES)->and($read['postings'])->toHaveCount(Arbeitnow::MAX_PAGES * 5);
});

it('keeps what Arbeitnow gave when Cloudflare steps in, and fails when it refuses the first page', function () {
    $challenge = Http::response('<html>Just a moment...</html>', 403, ['Content-Type' => 'text/html']);
    $next = fn (int $p) => ['next' => "https://www.arbeitnow.com/api/job-board-api?page={$p}"];
    Http::fake(['www.arbeitnow.com/*' => Http::sequence()
        ->push(['data' => arbeitnowPage(1), 'links' => $next(2)])
        ->push(['data' => [arbeitnowJob(6, 'PHP Developer')], 'links' => $next(3)])
        ->whenEmpty($challenge)]);

    $r = app(Discovery::class)->run(new Arbeitnow);
    expect($r['pages'])->toBe(2)->and($r['added'])->toBe(1)->and(JobBoard::for('arbeitnow')->last_error)->toBeNull();

    Http::swap(new Factory);
    $page = Http::response('<html>Just a moment...</html>', 200, ['Content-Type' => 'text/html']);
    Http::fake(['www.arbeitnow.com/*' => $page]);
    expect(fn () => (new Arbeitnow)->fetchPages(fn () => false))->toThrow(RuntimeException::class, 'Arbeitnow refused');
});

it('skips postings seen before, and looks at the dropped ones again when the keywords change', function () {
    fakeArbeitnowPages([
        1 => [arbeitnowJob(1, 'PHP Developer'), arbeitnowJob(2, 'Laravel Developer'), arbeitnowJob(3)],
    ]);
    app(Discovery::class)->run(new Arbeitnow);
    expect(SeenPosting::orderBy('external_id')->pluck('kept', 'external_id')->all())
        ->toBe(['job-1' => true, 'job-2' => false, 'job-3' => false]);

    $again = app(Discovery::class)->run(new Arbeitnow);
    expect($again)->toMatchArray(['found' => 3, 'matched' => 0, 'added' => 0]);

    Profile::current()->update(['must_have_keywords' => ['php', 'laravel']]);
    $after = app(Discovery::class)->run(new Arbeitnow);

    expect($after)->toMatchArray(['matched' => 1, 'added' => 1])
        ->and(JobPosting::orderBy('id')->pluck('title')->all())->toBe(['PHP Developer', 'Laravel Developer']);
});

it('forgets postings seen more than the keeping period ago', function () {
    fakeArbeitnowPages([1 => [arbeitnowJob(1, 'PHP Developer')]]);
    app(Discovery::class)->run(new Arbeitnow);
    JobPosting::query()->delete();

    $this->travel(Discovery::SEEN_DAYS + 1)->days();
    fakeArbeitnowPages([1 => [arbeitnowJob(1, 'PHP Developer')]]);
    $r = app(Discovery::class)->run(new Arbeitnow);

    expect($r['added'])->toBe(1)->and(SeenPosting::count())->toBe(1);
});

it('keeps a posting with a broken optional field, and leaves out one with a broken required field', function () {
    $warnings = logWarnings();
    fakeArbeitnowPages([1 => [
        arbeitnowJob(1), [...arbeitnowJob(2), 'remote' => 'no'], [...arbeitnowJob(3), 'url' => null],
    ]]);

    expect(array_map(fn (FoundPosting $p) => $p->externalId, (new Arbeitnow)->fetch([])))->toBe(['job-1', 'job-2'])
        ->and($warnings->getArrayCopy())->toHaveCount(2)
        ->and($warnings[0])->toStartWith('Arbeitnow: posting 1: remote ignored: ')
        ->and($warnings[1])->toStartWith('Arbeitnow: posting 2 left out: url: ');
});

it('keeps what it found when a later page has no list of jobs', function () {
    fakeArbeitnowPages([1 => arbeitnowPage(1), 2 => 'oops']);

    expect((new Arbeitnow)->fetch([]))->toHaveCount(5);
});
