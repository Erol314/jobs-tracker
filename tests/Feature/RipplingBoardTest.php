<?php

declare(strict_types=1);

use App\Discovery\Boards\Rippling;
use App\Models\AtsCompany;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake(syncWithCarbon: true);
    $this->travelTo(CarbonImmutable::parse('2026-12-26 12:00:00'));
    AtsCompany::create(['provider' => 'rippling', 'token' => 'acme', 'name' => 'Acme Labs']);
});

/** @return array<string, mixed> one job as the board's list gives it */
function ripplingItem(string $id, string $title, string $where = 'Remote'): array
{
    return ['uuid' => $id, 'name' => $title, 'url' => "https://ats.rippling.com/acme/jobs/{$id}",
        'department' => ['id' => 'Engineering', 'label' => 'Engineering'],
        'workLocation' => ['id' => $where, 'label' => $where]];
}

/**
 * @param  list<string>  $where
 * @return array<string, mixed> one job as its own address gives it
 */
function ripplingJob(string $id, string $title, array $where = ['Remote']): array
{
    return ['uuid' => $id, 'name' => $title, 'url' => "https://ats.rippling.com/acme/jobs/{$id}",
        'description' => ['company' => '<p>About <b>Acme</b>.</p>', 'role' => '<p>We use <b>PHP</b>.</p>'],
        'workLocations' => $where, 'department' => ['name' => 'Platform', 'base_department' => 'Engineering'],
        'employmentType' => ['label' => 'SALARIED_FT', 'id' => 'Salaried, full-time'],
        'createdOn' => '2026-12-18T04:00:00.000000-08:00', 'companyName' => 'Acme Labs'];
}

/** @param  array<string, array<string, mixed>>  $details  job id => its detail */
function fakeRippling(array $list, array $details = []): void
{
    Http::fake(function (Request $request) use ($list, $details) {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        if (str_ends_with($path, '/board/acme/jobs')) {
            return Http::response($list);
        }
        $id = basename($path);

        return isset($details[$id]) ? Http::response($details[$id]) : Http::response(['ok' => false], 404);
    });
}

it('maps a Rippling job, reading its description from its own address', function () {
    fakeRippling([ripplingItem('r1', 'Senior PHP Developer')], ['r1' => ripplingJob('r1', 'Senior PHP Developer')]);

    $p = (new Rippling)->fetch(['php'])[0];

    expect($p->externalId)->toBe('r1')
        ->and($p->url)->toBe('https://ats.rippling.com/acme/jobs/r1')
        ->and($p->title)->toBe('Senior PHP Developer')
        ->and($p->company)->toBe('Acme Labs')
        ->and($p->location)->toBe('Remote')
        ->and($p->description)->toContain('We use **PHP**.')
        ->and($p->description)->toContain('About **Acme**.')
        ->and($p->postedAt?->utc()->toIso8601String())->toBe('2026-12-18T12:00:00+00:00')
        ->and($p->tags)->toBe(['Platform', 'Salaried, full-time'])
        ->and($p->workplace)->toBe('remote');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.rippling.com/platform/api/ats/v1/board/acme/jobs');
});

it('reads details only for jobs whose title holds a keyword', function () {
    fakeRippling(
        [ripplingItem('r1', 'Senior PHP Developer'), ripplingItem('r2', 'Head of Sales', 'Belgrade, Serbia')],
        ['r1' => ripplingJob('r1', 'Senior PHP Developer')],
    );

    $found = (new Rippling)->fetch(['php']);

    expect($found)->toHaveCount(2)
        ->and($found[1]->title)->toBe('Head of Sales')
        ->and($found[1]->description)->toBe('')
        ->and($found[1]->places)->toBe([['city' => 'Belgrade', 'country' => 'RS']]);
    Http::assertSentCount(2); // the list and one job
});

it('keeps a job whose details could not be read, without a description', function () {
    fakeRippling([ripplingItem('r1', 'Senior PHP Developer')]);

    expect((new Rippling)->fetch(['php'])[0]->description)->toBe('');
});

it('reads at most MAX_DETAILS jobs of one company', function () {
    $items = array_map(fn (int $n) => ripplingItem("r{$n}", "PHP Developer {$n}"), range(1, Rippling::MAX_DETAILS + 5));
    $details = [];
    foreach ($items as $i) {
        $details[$i['uuid']] = ripplingJob($i['uuid'], $i['name']);
    }
    fakeRippling($items, $details);

    expect((new Rippling)->fetch(['php']))->toHaveCount(Rippling::MAX_DETAILS + 5);
    Http::assertSentCount(1 + Rippling::MAX_DETAILS);
});

it('finds the board in a Rippling address', function (string $input, ?string $token) {
    expect(Rippling::tokenFromInput($input))->toBe($token);
})->with([
    ['acme', 'acme'],
    ['https://ats.rippling.com/acme/jobs', 'acme'],
    ['https://ats.rippling.com/acme/jobs/4f9194e8-c53b-4bb6-88c8-5c9bf13bb259', 'acme'],
    ['ats.rippling.com/en-GB/acme/jobs', 'acme'],
    ['https://api.rippling.com/platform/api/ats/v1/board/acme/jobs', 'acme'],
    ['https://www.rippling.com/careers', null],
    ['https://jobs.lever.co/acme', null],
]);

it('says a missing board is missing', function () {
    Http::fake(['api.rippling.com/*' => Http::response(['ok' => false], 404)]);

    expect((new Rippling)->probe('nobody')['status'])->toBe('missing');
});
