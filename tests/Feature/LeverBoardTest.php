<?php

declare(strict_types=1);

use App\Discovery\Boards\Lever;
use App\Discovery\FoundPosting;
use App\Models\AtsCompany;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake(syncWithCarbon: true);
    $this->travelTo(CarbonImmutable::parse('2026-12-26 12:00:00'));
    AtsCompany::create(['provider' => 'lever', 'token' => 'acme', 'name' => 'Acme Labs']);
});

/** @param  array<string, mixed>  $overrides */
function leverJob(string $id, array $overrides = []): array
{
    return [
        'id' => $id, 'text' => 'Senior PHP Developer',
        'categories' => ['commitment' => 'Full-time', 'department' => 'Engineering', 'team' => 'Platform',
            'location' => 'Belgrade', 'allLocations' => ['Belgrade']],
        'country' => 'RS', 'workplaceType' => 'remote', 'createdAt' => 1797595200000, // 2026-12-18 12:00 UTC
        'description' => '<div>We use <b>PHP</b>.</div>',
        'lists' => [['text' => 'What you bring', 'content' => '<li>Laravel</li><li>MySQL</li>']],
        'additional' => '<div>Apply soon.</div>',
        'hostedUrl' => "https://jobs.lever.co/acme/{$id}", ...$overrides,
    ];
}

function fakeLever(array $jobs, string $url = 'api.lever.co/v0/postings/acme*'): void
{
    Http::fake([$url => Http::response($jobs)]);
}

it('maps a Lever posting', function () {
    fakeLever([leverJob('l1')]);

    $p = (new Lever)->fetch(['php'])[0];

    expect($p->externalId)->toBe('l1')
        ->and($p->url)->toBe('https://jobs.lever.co/acme/l1')
        ->and($p->title)->toBe('Senior PHP Developer')
        ->and($p->company)->toBe('Acme Labs')
        ->and($p->location)->toBe('Belgrade')
        ->and($p->description)->toContain('We use **PHP**.')
        ->and($p->description)->toContain('### What you bring')
        ->and($p->description)->toContain('Laravel')
        ->and($p->description)->toContain('Apply soon.')
        ->and($p->postedAt->toIso8601String())->toBe('2026-12-18T12:00:00+00:00')
        ->and($p->tags)->toBe(['Engineering', 'Platform', 'Full-time'])
        ->and($p->workplace)->toBe('remote')
        ->and($p->places)->toBe([['city' => 'Belgrade', 'country' => 'RS']])
        ->and($p->allowedCountries)->toBe(['Serbia']);
});

it('takes the workplace from workplaceType, else from the location text', function (array $fields, string $workplace) {
    fakeLever([leverJob('l1', $fields)]);

    expect((new Lever)->fetch(['php'])[0]->workplace)->toBe($workplace);
})->with([
    [['workplaceType' => 'hybrid'], 'hybrid'],
    [['workplaceType' => 'onsite'], 'onsite'],
    [['workplaceType' => 'unspecified', 'categories' => ['allLocations' => ['Remote - Europe']]], 'remote'],
    [['workplaceType' => 'unspecified'], 'onsite'],
]);

it('leaves the country code out when the text names a region', function () {
    fakeLever([leverJob('l1', ['country' => 'ES', 'categories' => ['allLocations' => ['Remote, EU']]])]);

    expect((new Lever)->fetch(['php'])[0]->allowedCountries)->toBe(['EU']);
});

it('keeps the country code to a one-location posting', function () {
    fakeLever([leverJob('l1', [
        'country' => 'US', 'categories' => ['allLocations' => ['Belgrade', 'Remote - Europe']],
    ])]);

    $p = (new Lever)->fetch(['php'])[0];

    expect($p->location)->toBe('Belgrade; Remote - Europe')
        ->and($p->allowedCountries)->toBe(['Europe']);
});

it('reads a board on the EU host', function () {
    AtsCompany::query()->delete();
    AtsCompany::create(['provider' => 'lever', 'token' => 'eu:acme', 'name' => 'Acme EU']);
    fakeLever([leverJob('l1')], 'api.eu.lever.co/v0/postings/acme*');

    expect((new Lever)->fetch(['php']))->toHaveCount(1)
        ->and((new Lever)->publicUrl('eu:acme'))->toBe('https://jobs.eu.lever.co/acme');
});

it('reads the token from a board address', function (string $input, ?string $token) {
    expect(Lever::tokenFromInput($input))->toBe($token);
})->with([
    ['acme', 'acme'],
    ['https://jobs.lever.co/acme', 'acme'],
    ['jobs.lever.co/acme/0b1c2d3e-aaaa-bbbb-cccc-000000000000', 'acme'],
    ['https://jobs.eu.lever.co/acme', 'eu:acme'],
    ['https://api.lever.co/v0/postings/acme?mode=json', 'acme'],
    ['https://api.eu.lever.co/v0/postings/acme', 'eu:acme'],
    ['https://example.com/acme', null],
]);

it('keeps a posting with a broken optional field, and leaves out one with a broken required field', function () {
    $warnings = logWarnings();
    fakeLever([leverJob('l1'), leverJob('l2', ['createdAt' => 'yesterday']), leverJob('l3', ['hostedUrl' => 7])]);

    expect(array_map(fn (FoundPosting $p) => $p->externalId, (new Lever)->fetch(['php'])))->toBe(['l1', 'l2'])
        ->and($warnings->getArrayCopy())->toHaveCount(2)
        ->and($warnings[0])->toStartWith('Lever: posting 1: createdAt ignored: ')
        ->and($warnings[1])->toStartWith('Lever: posting 2 left out: hostedUrl: ');
});
