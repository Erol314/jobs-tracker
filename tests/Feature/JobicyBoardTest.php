<?php

declare(strict_types=1);

use App\Discovery\Boards\Jobicy;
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

/** @return array<string, mixed> one Jobicy job, open to the USA */
function jobicyJob(int $n, string $title = 'Data Engineer', string $geo = 'USA'): array
{
    return [
        'id' => $n, 'url' => "https://jobicy.com/jobs/{$n}-job", 'jobTitle' => $title, 'companyName' => "Co {$n}",
        'jobIndustry' => ['Software Engineering'], 'jobGeo' => $geo, 'jobDescription' => '<p>We build things.</p>',
        'pubDate' => now()->subDay()->toIso8601String(),
    ];
}

/** @return list<array<string, mixed>> $count jobs numbered from $from */
function jobicyPage(int $from, int $count = 5): array
{
    return array_map(fn (int $n) => jobicyJob($n), range($from, $from + $count - 1));
}

/**
 * @param  array<int, list<array<string, mixed>>|string>  $pages  page number => jobs (a string: a broken answer);
 *                                                                nextCursor "c<n>" leads to page n
 */
function fakeJobicyPages(array $pages): void
{
    Http::swap(new Factory);
    Http::fake(['jobicy.com/*' => function (Request $request) use ($pages) {
        $page = (int) substr((string) ($request->data()['cursor'] ?? 'c1'), 1);
        $next = isset($pages[$page + 1]) ? 'c'.($page + 1) : null;

        return Http::response(['jobs' => $pages[$page] ?? [], 'nextCursor' => $next, 'hasMore' => $next !== null]);
    }]);
}

beforeEach(function () {
    Queue::fake();
    Sleep::fake(syncWithCarbon: true);
    Profile::current()->update([
        'residence_country' => 'RS', 'must_have_keywords' => ['php'], 'must_not_keywords' => [],
    ]);
});

it('asks Jobicy for engineering jobs and reads each job', function () {
    fakeJobicyPages([1 => [jobicyJob(7, 'PHP &amp; Laravel Engineer', 'Canada,  USA')]]);

    $p = (new Jobicy)->fetch([])[0];

    expect($p)->externalId->toBe('7')->url->toBe('https://jobicy.com/jobs/7-job')->title->toBe('PHP & Laravel Engineer')
        ->company->toBe('Co 7')->location->toBe('Remote (Canada, USA)')->allowedCountries->toBe(['Canada', 'USA'])
        ->workplace->toBe('remote')->tags->toBe(['Software Engineering'])->description->toBe('We build things.');
    Http::assertSent(fn (Request $req) => str_ends_with($req->url(), '/api/jobs?industry=engineering&count=100'));
});

it('keeps the company slug as a hint to its job board', function () {
    fakeJobicyPages([1 => [[...jobicyJob(1), 'companySlug' => 'trm-labs'], jobicyJob(2)]]);

    [$with, $without] = (new Jobicy)->fetch([]);

    expect($with->companyHints)->toBe(['trm-labs'])->and($without->companyHints)->toBe([]);
});

it('treats Anywhere, or no place, as open to anyone', function () {
    fakeJobicyPages([1 => [jobicyJob(1, geo: 'Anywhere'), jobicyJob(2, geo: '')]]);

    [$anywhere, $unknown] = (new Jobicy)->fetch([]);

    expect($anywhere)->location->toBe('Remote, worldwide')->allowedCountries->toBeNull()
        ->and($unknown)->location->toBe('Remote')->allowedCountries->toBeNull();
});

it('drops jobs limited to countries the owner cannot work from', function () {
    fakeJobicyPages([1 => [jobicyJob(1, 'PHP Developer'), jobicyJob(2, 'Laravel PHP Engineer', 'Serbia,  USA')]]);

    $r = app(Discovery::class)->run(new Jobicy);

    expect($r)->toMatchArray(['found' => 2, 'added' => 1])
        ->and(JobPosting::sole())->title->toBe('Laravel PHP Engineer')->source->toBe('jobicy');
});

it('follows the cursor with a pause, and stops at a page earlier runs saw', function () {
    fakeJobicyPages([1 => jobicyPage(1), 2 => jobicyPage(6), 3 => jobicyPage(11)]);
    $read = (new Jobicy)->fetchPages(fn () => false);
    expect($read['pages'])->toBe(3)->and($read['postings'])->toHaveCount(15);
    Http::assertSent(fn (Request $req) => ($req->data()['cursor'] ?? null) === 'c3');
    Sleep::assertSleptTimes(2);

    $read = (new Jobicy)->fetchPages(fn (string $id) => (int) $id >= 6);
    expect($read['pages'])->toBe(2);
});

it('keeps what it read when a later page is refused, and fails when the first one is', function () {
    Http::fake(['jobicy.com/*' => Http::sequence()
        ->push(['jobs' => [jobicyJob(1, 'PHP Developer', 'Serbia')], 'nextCursor' => 'c2'])
        ->whenEmpty(Http::response(['error' => 'rate limited'], 429))]);

    $r = app(Discovery::class)->run(new Jobicy);
    expect($r)->toMatchArray(['pages' => 1, 'added' => 1])->and(JobBoard::for('jobicy')->last_error)->toBeNull();

    Http::swap(new Factory);
    Http::fake(['jobicy.com/*' => Http::response(['error' => 'rate limited'], 429)]);
    expect(fn () => (new Jobicy)->fetchPages(fn () => false))->toThrow(RuntimeException::class, 'Jobicy refused');
});

it('keeps a posting with a broken optional field, and leaves out one with a broken required field', function () {
    $warnings = logWarnings();
    fakeJobicyPages([1 => [
        jobicyJob(1), [...jobicyJob(2), 'jobIndustry' => 'IT'], [...jobicyJob(3), 'jobTitle' => null],
    ]]);

    expect(array_map(fn (FoundPosting $p) => $p->externalId, (new Jobicy)->fetch([])))->toBe(['1', '2'])
        ->and($warnings->getArrayCopy())->toHaveCount(2)
        ->and($warnings[0])->toStartWith('Jobicy: posting 1: jobIndustry ignored: ')
        ->and($warnings[1])->toStartWith('Jobicy: posting 2 left out: jobTitle: ');
});

it('keeps what it found when a later page has no list of jobs', function () {
    fakeJobicyPages([1 => jobicyPage(1), 2 => 'oops']);

    expect((new Jobicy)->fetch([]))->toHaveCount(5);
});
