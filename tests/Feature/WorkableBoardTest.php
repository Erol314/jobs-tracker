<?php

declare(strict_types=1);

use App\Discovery\Boards\Workable;
use App\Discovery\FoundPosting;
use App\Models\AtsCompany;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake(syncWithCarbon: true);
    $this->travelTo(CarbonImmutable::parse('2026-12-26 12:00:00'));
    AtsCompany::create(['provider' => 'workable', 'token' => 'acme', 'name' => 'Acme Labs']);
});

/** @param  array<string, mixed>  $overrides */
function workableJob(string $shortcode, array $overrides = []): array
{
    return [
        'title' => 'Senior PHP Developer', 'shortcode' => $shortcode, 'employment_type' => 'Full-time',
        'telecommuting' => true, 'department' => 'Engineering', 'url' => "https://apply.workable.com/j/{$shortcode}",
        'published_on' => '2026-12-18', 'created_at' => '2026-12-17', 'country' => 'Serbia', 'city' => 'Belgrade',
        'state' => 'Belgrade',
        'locations' => [['country' => 'Serbia', 'countryCode' => 'RS', 'city' => 'Belgrade', 'region' => 'Belgrade',
            'hidden' => false]],
        'description' => '<p>We use <b>PHP</b>.</p>', ...$overrides,
    ];
}

/** @param  list<array<string, mixed>>  $modes  jobs API results */
function fakeWorkable(array $jobs, array $modes = []): void
{
    Http::fake([
        'apply.workable.com/api/v1/widget/accounts/acme*' => Http::response(['name' => 'Acme', 'jobs' => $jobs]),
        'apply.workable.com/api/v3/accounts/acme/jobs' => Http::response(['results' => $modes, 'total' => 1]),
    ]);
}

it('maps a Workable posting', function () {
    fakeWorkable([workableJob('AB12')]);

    $p = (new Workable)->fetch(['php'])[0];

    expect($p->externalId)->toBe('AB12')
        ->and($p->url)->toBe('https://apply.workable.com/j/AB12')
        ->and($p->company)->toBe('Acme Labs')
        ->and($p->location)->toBe('Belgrade, Serbia')
        ->and($p->description)->toBe('We use **PHP**.')
        ->and($p->postedAt->toIso8601String())->toBe('2026-12-18T00:00:00+00:00')
        ->and($p->tags)->toBe(['Engineering', 'Full-time'])
        ->and($p->workplace)->toBe('remote')
        ->and($p->places)->toBe([['city' => 'Belgrade', 'country' => 'RS']])
        ->and($p->allowedCountries)->toBe(['Serbia']);
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/api/v3/'));
});

it('asks the jobs API for the work mode of a non-remote job with a keyword in its title', function () {
    fakeWorkable(
        [workableJob('AB12', ['telecommuting' => false]), workableJob('CD34', ['telecommuting' => false])],
        [['shortcode' => 'AB12', 'workplace' => 'hybrid'], ['shortcode' => 'CD34', 'workplace' => 'on_site']],
    );

    $found = (new Workable)->fetch(['php']);

    expect(array_map(fn ($p) => $p->workplace, $found))->toBe(['hybrid', 'onsite'])
        ->and($found[0]->allowedCountries)->toBeNull();
    Http::assertSentCount(2);
});

it('leaves the work mode unknown when no title holds a keyword', function () {
    fakeWorkable([workableJob('AB12', ['telecommuting' => false, 'title' => 'Office Manager'])]);

    expect((new Workable)->fetch(['php'])[0]->workplace)->toBeNull();
    Http::assertSentCount(1);
});

it('gives the company name when a board is probed', function () {
    fakeWorkable([]);

    expect((new Workable)->probe('acme'))->toBe(['status' => 'ok', 'name' => 'Acme', 'titles' => []]);
});

it('reads the token from a board address', function (string $input, ?string $token) {
    expect(Workable::tokenFromInput($input))->toBe($token);
})->with([
    ['acme', 'acme'],
    ['https://apply.workable.com/acme/', 'acme'],
    ['apply.workable.com/acme/j/AB12CD34EF/', 'acme'],
    ['https://acme.workable.com', 'acme'],
    ['https://apply.workable.com/api/v1/widget/accounts/acme?details=true', 'acme'],
    ['https://apply.workable.com/j/AB12CD34EF', null],
    ['https://www.workable.com/', null],
    ['https://example.com/acme', null],
]);

it('keeps a posting with a broken optional field, and leaves out one with a broken required field', function () {
    $warnings = logWarnings();
    fakeWorkable([
        workableJob('AB12'), workableJob('CD34', ['locations' => 'Belgrade']), workableJob('EF56', ['title' => []]),
    ]);

    expect(array_map(fn (FoundPosting $p) => $p->externalId, (new Workable)->fetch(['php'])))->toBe(['AB12', 'CD34'])
        ->and($warnings->getArrayCopy())->toHaveCount(2)
        ->and($warnings[0])->toStartWith('Workable: posting 1: locations ignored: ')
        ->and($warnings[1])->toStartWith('Workable: posting 2 left out: title: ');
});
