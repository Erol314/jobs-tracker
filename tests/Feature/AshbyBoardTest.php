<?php

use App\Discovery\Boards\Ashby;
use App\Discovery\FoundPosting;
use App\Models\AtsCompany;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake(syncWithCarbon: true);
    $this->travelTo(CarbonImmutable::parse('2026-12-26 12:00:00'));
    AtsCompany::create(['provider' => 'ashby', 'token' => 'Acme', 'name' => 'Acme Labs']);
});

/** @param  array<string, mixed>  $overrides */
function ashbyJob(string $id, array $overrides = []): array
{
    return [
        'id' => $id, 'title' => 'Backend Engineer (PHP)', 'department' => 'Engineering', 'team' => 'Platform',
        'employmentType' => 'FullTime', 'location' => 'Remote - European Union',
        'secondaryLocations' => [
            ['location' => 'Spain', 'address' => ['postalAddress' => ['addressCountry' => 'Spain']]],
        ],
        'publishedAt' => '2026-12-18T09:00:00.000+00:00', 'isListed' => true, 'isRemote' => true,
        'workplaceType' => 'Remote', 'address' => ['postalAddress' => ['addressCountry' => 'European Union']],
        'jobUrl' => "https://jobs.ashbyhq.com/Acme/{$id}", 'descriptionHtml' => '<p>We use <b>PHP</b>.</p>',
        'descriptionPlain' => 'We use PHP.', ...$overrides,
    ];
}

function fakeAshby(array $jobs): void
{
    Http::fake([
        'api.ashbyhq.com/posting-api/job-board/Acme' => Http::response(['jobs' => $jobs, 'apiVersion' => '1']),
    ]);
}

it('maps an Ashby posting', function () {
    fakeAshby([ashbyJob('a1')]);

    $p = (new Ashby)->fetch(['php'])[0];

    expect($p)->toBeInstanceOf(FoundPosting::class)
        ->and($p->externalId)->toBe('a1')
        ->and($p->url)->toBe('https://jobs.ashbyhq.com/Acme/a1')
        ->and($p->company)->toBe('Acme Labs')
        ->and($p->location)->toBe('Remote - European Union; Spain')
        ->and($p->description)->toBe('We use **PHP**.')
        ->and($p->postedAt->toIso8601String())->toBe('2026-12-18T09:00:00+00:00')
        ->and($p->tags)->toBe(['Engineering', 'FullTime'])
        ->and($p->workplace)->toBe('remote')
        ->and($p->allowedCountries)->toBe(['Spain', 'EU']);
});

it('takes the workplace from the structured fields', function (array $fields, string $workplace) {
    fakeAshby([ashbyJob('a1', ['location' => 'Belgrade', 'secondaryLocations' => [], ...$fields])]);

    expect((new Ashby)->fetch(['php'])[0]->workplace)->toBe($workplace);
})->with([
    [['workplaceType' => 'Hybrid', 'isRemote' => false], 'hybrid'],
    [['workplaceType' => 'OnSite', 'isRemote' => false], 'onsite'],
    [['workplaceType' => null, 'isRemote' => true], 'remote'],
    [['workplaceType' => null, 'isRemote' => false], 'onsite'],
]);

it('skips unlisted jobs and falls back to the plain description', function () {
    fakeAshby([ashbyJob('a1', ['isListed' => false]), ashbyJob('a2', ['descriptionHtml' => null])]);

    $found = (new Ashby)->fetch(['php']);

    expect(array_map(fn (FoundPosting $p) => $p->externalId, $found))->toBe(['a2'])
        ->and($found[0]->description)->toBe('We use PHP.');
});

it('uses the structured country over the location text', function () {
    fakeAshby([ashbyJob('a1', [
        'workplaceType' => 'OnSite', 'isRemote' => false, 'location' => 'Belgrade', 'secondaryLocations' => [],
        'address' => ['postalAddress' => ['addressCountry' => 'Serbia', 'addressLocality' => 'Belgrade']],
    ])]);

    expect((new Ashby)->fetch(['php'])[0]->places)->toBe([['city' => 'Belgrade', 'country' => 'RS']]);
});

it('reads a token from a board URL', function (string $input, ?string $token) {
    expect(Ashby::tokenFromInput($input))->toBe($token);
})->with([
    ['https://jobs.ashbyhq.com/Acme', 'Acme'],
    ['https://jobs.ashbyhq.com/acme.io/5e1f?utm_source=x', 'acme.io'],
    ['jobs.ashbyhq.com/Acme%20Labs', 'Acme Labs'],
    ['https://api.ashbyhq.com/posting-api/job-board/acme', 'acme'],
    ['acme', 'acme'],
    ['https://example.com/acme', null],
]);

it('keeps a posting with a broken optional field, and leaves out one with a broken required field', function () {
    $warnings = logWarnings();
    fakeAshby([ashbyJob('a1'), ashbyJob('a2', ['isRemote' => 'yes']), ashbyJob('a3', ['title' => null])]);

    expect(array_map(fn (FoundPosting $p) => $p->externalId, (new Ashby)->fetch(['php'])))->toBe(['a1', 'a2'])
        ->and($warnings->getArrayCopy())->toHaveCount(2)
        ->and($warnings[0])->toStartWith('Ashby: posting 1: isRemote ignored: ')
        ->and($warnings[1])->toStartWith('Ashby: posting 2 left out: title: ');
});
