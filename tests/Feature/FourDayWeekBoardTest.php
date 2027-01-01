<?php

declare(strict_types=1);

use App\Discovery\Boards\FourDayWeek;
use App\Discovery\Discovery;
use App\Discovery\FoundPosting;
use App\Models\JobBoard;
use App\Models\JobPosting;
use App\Models\Profile;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

/** @return array<string, mixed> one 4dayweek.io job, posted $daysAgo days ago, remote from the United States */
function fourDayWeekJob(int $n, string $title = 'Data Engineer', int $daysAgo = 3): array
{
    return [
        'id' => "uuid-{$n}", 'slug' => "job-{$n}", 'url' => "https://4dayweek.io/job/job-{$n}", 'title' => $title,
        'description' => "## About\n\nWe build things.", 'role' => 'Engineer', 'work_arrangement' => 'remote',
        'locations' => [['country' => 'United States', 'continent' => 'North America', 'work_arrangement' => 'remote']],
        'stack' => [['name' => 'Python', 'slug' => 'python']],
        'posted_at' => now()->subDays($daysAgo)->toIso8601String(),
        'company' => ['name' => "Co {$n}", 'hires_worldwide' => false],
    ];
}

/** @return list<array<string, mixed>> $count jobs numbered from $from */
function fourDayWeekPage(int $from, int $count = 5, int $daysAgo = 3): array
{
    return array_map(fn (int $n) => fourDayWeekJob($n, daysAgo: $daysAgo), range($from, $from + $count - 1));
}

/**
 * @param  array<int, list<array<string, mixed>>|string>  $pages  page number => jobs (a string: a broken answer);
 *                                                                has_more while pages follow
 */
function fakeFourDayWeekPages(array $pages): void
{
    Http::swap(new Factory);
    Http::fake(['4dayweek.io/*' => function (Request $request) use ($pages) {
        $page = (int) ($request->data()['page'] ?? 1);

        return Http::response(['data' => $pages[$page] ?? [], 'page' => $page, 'has_more' => isset($pages[$page + 1])]);
    }]);
}

beforeEach(function () {
    Queue::fake();
    Sleep::fake(syncWithCarbon: true);
    Profile::current()->update([
        'residence_country' => 'RS', 'must_have_keywords' => ['php'], 'must_not_keywords' => [],
    ]);
});

it('asks 4dayweek.io for remote engineering jobs, newest first, and reads each job', function () {
    fakeFourDayWeekPages([1 => [[
        ...fourDayWeekJob(1, 'Senior PHP Engineer'),
        'locations' => [
            ['country' => 'Serbia', 'work_arrangement' => 'remote'], ['continent' => 'Europe'],
            ['city' => 'London', 'country' => 'United Kingdom', 'work_arrangement' => 'hybrid'],
        ],
    ]]]);

    $p = (new FourDayWeek)->fetch([])[0];

    expect($p)->externalId->toBe('uuid-1')->url->toBe('https://4dayweek.io/job/job-1')->company->toBe('Co 1')
        ->location->toBe('Remote (Serbia, Europe)')->allowedCountries->toBe(['Serbia', 'Europe'])
        ->workplace->toBe('remote')->tags->toBe(['Engineer', 'Python'])
        ->description->toBe("## About\n\nWe build things.");
    Http::assertSent(fn (Request $req) => str_ends_with(
        $req->url(), '/api/v2/jobs?category=engineering&work_arrangement=remote&sort=date&limit=100&page=1'
    ));
});

it('keeps the first label of the company website as a hint to its job board', function () {
    fakeFourDayWeekPages([1 => [
        [...fourDayWeekJob(1), 'company' => ['name' => 'SplitMetrics', 'website' => 'https://www.splitmetrics.com/']],
        fourDayWeekJob(2),
    ]]);

    [$with, $without] = (new FourDayWeek)->fetch([]);

    expect($with->companyHints)->toBe(['splitmetrics'])->and($without->companyHints)->toBe([]);
});

it('treats a company that hires worldwide, or a job without places, as open to anyone', function () {
    fakeFourDayWeekPages([1 => [
        [...fourDayWeekJob(1), 'company' => ['name' => 'Anywhere', 'hires_worldwide' => true]],
        [...fourDayWeekJob(2), 'locations' => []],
    ]]);

    [$worldwide, $unknown] = (new FourDayWeek)->fetch([]);

    expect($worldwide)->location->toBe('Remote, worldwide')->allowedCountries->toBeNull()
        ->and($unknown)->location->toBe('Remote')->allowedCountries->toBeNull();
});

it('drops jobs limited to countries the owner cannot work from', function () {
    fakeFourDayWeekPages([1 => [
        fourDayWeekJob(1, 'PHP Developer'),
        [...fourDayWeekJob(2, 'Laravel PHP Engineer'), 'company' => ['name' => 'Global', 'hires_worldwide' => true]],
    ]]);

    $r = app(Discovery::class)->run(new FourDayWeek);

    expect($r)->toMatchArray(['found' => 2, 'added' => 1])
        ->and(JobPosting::sole())->title->toBe('Laravel PHP Engineer')->source->toBe('fourdayweek');
});

it('reads page by page with a pause, until the last page', function () {
    fakeFourDayWeekPages([1 => fourDayWeekPage(1), 2 => fourDayWeekPage(6), 3 => fourDayWeekPage(11)]);

    $read = (new FourDayWeek)->fetchPages(fn () => false);

    expect($read['pages'])->toBe(3)->and($read['postings'])->toHaveCount(15);
    Sleep::assertSleptTimes(2);
});

it('reads past seen jobs while they are recent enough for a late listing to hide among them', function () {
    fakeFourDayWeekPages([
        1 => fourDayWeekPage(1, daysAgo: 1), 2 => fourDayWeekPage(6),
        3 => fourDayWeekPage(11), 4 => [fourDayWeekJob(20)],
    ]);

    // Pages 1-2 seen before: page 1 is too recent to stop at, page 2 is old enough.
    $read = (new FourDayWeek)->fetchPages(fn (string $id) => (int) substr($id, 5) <= 10);

    expect($read['pages'])->toBe(2);
});

it('stops at a page of old jobs, and at the page limit', function () {
    $old = FourDayWeek::MAX_AGE_DAYS + 2;
    fakeFourDayWeekPages([1 => fourDayWeekPage(1), 2 => fourDayWeekPage(6, daysAgo: $old), 3 => fourDayWeekPage(11)]);
    expect((new FourDayWeek)->fetchPages(fn () => false)['pages'])->toBe(2);

    fakeFourDayWeekPages(array_combine(range(1, 30), array_map(fn (int $p) => fourDayWeekPage($p * 10), range(1, 30))));
    expect((new FourDayWeek)->fetchPages(fn () => false)['pages'])->toBe(FourDayWeek::MAX_PAGES);
});

it('keeps what it read when a later page is refused, and fails when the first one is', function () {
    Http::fake(['4dayweek.io/*' => Http::sequence()
        ->push(['data' => [fourDayWeekJob(1, 'PHP Developer')], 'has_more' => true])
        ->whenEmpty(Http::response(['error' => 'rate limited'], 429))]);
    Profile::current()->update(['residence_country' => 'US']);

    $r = app(Discovery::class)->run(new FourDayWeek);
    expect($r)->toMatchArray(['pages' => 1, 'added' => 1])->and(JobBoard::for('fourdayweek')->last_error)->toBeNull();

    Http::swap(new Factory);
    Http::fake(['4dayweek.io/*' => Http::response(['error' => 'rate limited'], 429)]);
    expect(fn () => (new FourDayWeek)->fetchPages(fn () => false))
        ->toThrow(RuntimeException::class, '4dayweek.io refused');
});

it('keeps a posting with a broken optional field, and leaves out one with a broken required field', function () {
    $warnings = logWarnings();
    fakeFourDayWeekPages([1 => [
        fourDayWeekJob(1), [...fourDayWeekJob(2), 'stack' => 'Python'], [...fourDayWeekJob(3), 'id' => 3],
    ]]);

    expect(array_map(fn (FoundPosting $p) => $p->externalId, (new FourDayWeek)->fetch([])))->toBe(['uuid-1', 'uuid-2'])
        ->and($warnings->getArrayCopy())->toHaveCount(2)
        ->and($warnings[0])->toStartWith('4dayweek.io: posting 1: stack ignored: ')
        ->and($warnings[1])->toStartWith('4dayweek.io: posting 2 left out: id: ');
});

it('keeps what it found when a later page has no list of jobs', function () {
    fakeFourDayWeekPages([1 => fourDayWeekPage(1), 2 => 'oops']);

    expect((new FourDayWeek)->fetch([]))->toHaveCount(5);
});
