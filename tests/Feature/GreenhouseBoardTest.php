<?php

use App\Discovery\Boards\Greenhouse;
use App\Discovery\Boards\Himalayas;
use App\Discovery\Discovery;
use App\Discovery\FoundPosting;
use App\Models\AtsCompany;
use App\Models\JobPosting;
use App\Models\Profile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Queue::fake();
    Sleep::fake(syncWithCarbon: true);
    $this->travelTo(CarbonImmutable::parse('2026-12-26 12:00:00'));
    Profile::current()->update(
        ['residence_country' => 'RS', 'work_modes' => ['remote'], 'must_have_keywords' => ['php']]
    );
});

function ghCompany(string $token, string $name = 'Acme'): AtsCompany
{
    return AtsCompany::create(['provider' => 'greenhouse', 'token' => $token, 'name' => $name]);
}

/** @param  array<string, mixed>  $overrides */
function ghJob(int $id, string $title = 'Senior PHP Developer', array $overrides = []): array
{
    return [
        'id' => $id, 'absolute_url' => "https://job-boards.greenhouse.io/acme/jobs/{$id}", 'title' => $title,
        'company_name' => 'Acme', 'location' => ['name' => 'Remote (Europe)'], 'offices' => [['name' => 'New York']],
        'departments' => [['name' => 'Engineering']], 'content' => '&lt;p&gt;We use PHP &amp;amp; Laravel.&lt;/p&gt;',
        'first_published' => '2026-12-20T10:00:00-05:00', 'updated_at' => '2026-12-22T10:00:00-05:00', ...$overrides,
    ];
}

it('maps a Greenhouse posting', function () {
    ghCompany('acme');
    Http::fake(['boards-api.greenhouse.io/v1/boards/acme/jobs*' => Http::response(['jobs' => [ghJob(7)]])]);

    $p = (new Greenhouse)->fetch(['php'])[0];

    expect($p)->toBeInstanceOf(FoundPosting::class)
        ->and($p->externalId)->toBe('7')
        ->and($p->url)->toBe('https://job-boards.greenhouse.io/acme/jobs/7')
        ->and($p->company)->toBe('Acme')
        ->and($p->location)->toBe('Remote (Europe)')
        ->and($p->description)->toBe('We use PHP & Laravel.')
        ->and($p->postedAt->toIso8601String())->toBe('2026-12-20T15:00:00+00:00')
        ->and($p->tags)->toBe(['Engineering'])
        ->and($p->workplace)->toBe('remote')
        ->and($p->allowedCountries)->toBe(['Europe']);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'content=true')
        && $r->header('User-Agent')[0] === 'jobs-tracker/1.0 (personal job search)');
    expect(AtsCompany::sole()->last_fetched_at)->not->toBeNull();
});

it('reads the offices only when the posting has no location', function () {
    ghCompany('acme');
    Http::fake(['boards-api.greenhouse.io/*' => Http::response(['jobs' => [
        ghJob(1, overrides: ['location' => ['name' => ''], 'offices' => [['name' => 'Belgrade, Serbia']]]),
    ]])]);

    $p = (new Greenhouse)->fetch(['php'])[0];

    expect($p->workplace)->toBe('onsite')
        ->and($p->places)->toBe([['city' => 'Belgrade', 'country' => 'RS']]);
});

it('drops postings older than 60 days', function () {
    ghCompany('acme');
    Http::fake(['boards-api.greenhouse.io/*' => Http::response(['jobs' => [
        ghJob(1), ghJob(2, overrides: ['first_published' => '2026-09-01T10:00:00Z']),
    ]])]);

    expect(array_map(fn (FoundPosting $p) => $p->externalId, (new Greenhouse)->fetch(['php'])))->toBe(['1']);
});

it('marks a board gone after three 404s and keeps going', function () {
    ghCompany('gone', 'Gone Inc');
    ghCompany('acme');
    Http::fake([
        'boards-api.greenhouse.io/v1/boards/gone/*' => Http::response(['status' => 404], 404),
        'boards-api.greenhouse.io/v1/boards/acme/*' => Http::response(['jobs' => [ghJob(1)]]),
    ]);

    foreach ([1, 2, 3] as $run) {
        expect((new Greenhouse)->fetch(['php']))->toHaveCount(1);
    }

    $gone = AtsCompany::where('token', 'gone')->sole();
    expect($gone->misses)->toBe(3)->and($gone->gone_at)->not->toBeNull()
        ->and(AtsCompany::due('greenhouse')->pluck('token')->all())->toBe(['acme']);
});

it('fails the run only when no board could be read', function () {
    ghCompany('acme');
    Http::fake(['boards-api.greenhouse.io/*' => Http::response('oops', 500)]);

    expect(fn () => (new Greenhouse)->fetch(['php']))->toThrow(RuntimeException::class);
    expect(AtsCompany::sole()->last_fetched_at)->toBeNull();
});

it('stops at the time budget and continues with the oldest-read companies next run', function () {
    foreach (range(1, 8) as $i) {
        ghCompany("c{$i}", "Company {$i}");
    }
    Http::fake(['boards-api.greenhouse.io/*' => function () {
        $this->travel(30)->seconds();

        return Http::response(['jobs' => []]);
    }]);

    (new Greenhouse)->fetch(['php']);
    $unread = AtsCompany::whereNull('last_fetched_at')->orderBy('id')->pluck('token')->all();

    expect($unread)->toBe(['c7', 'c8'])
        ->and(AtsCompany::due('greenhouse')->limit(2)->pluck('token')->all())->toBe(['c7', 'c8']);
});

it('links the same job from Himalayas instead of adding it', function () {
    Http::fake([
        'himalayas.app/*' => Http::response(['jobs' => [[
            'guid' => 'h1', 'applicationLink' => 'https://himalayas.app/companies/acme/jobs/h1',
            'title' => 'Senior PHP Developer', 'companyName' => 'Acme', 'locationRestrictions' => [],
            'description' => 'PHP', 'pubDate' => 1798000000,
        ]]], 200, ['Content-Type' => 'application/json']),
        'boards-api.greenhouse.io/*' => Http::response(['jobs' => [ghJob(1)]]),
    ]);
    ghCompany('acme');

    app(Discovery::class)->run(new Himalayas);
    app(Discovery::class)->run(new Greenhouse);

    expect(JobPosting::count())->toBe(1)
        ->and(JobPosting::sole()->also_seen)
        ->toBe([['source' => 'greenhouse', 'url' => 'https://job-boards.greenhouse.io/acme/jobs/1']]);
});

it('reads a token from a board URL', function (string $input, ?string $token) {
    expect(Greenhouse::tokenFromInput($input))->toBe($token);
})->with([
    ['https://boards.greenhouse.io/acme', 'acme'],
    ['https://job-boards.greenhouse.io/acme/jobs/123?gh_src=x', 'acme'],
    ['job-boards.greenhouse.io/acme', 'acme'],
    ['https://boards-api.greenhouse.io/v1/boards/acme/jobs', 'acme'],
    ['https://boards.greenhouse.io/embed/job_board?for=acme', 'acme'],
    ['applied_eng-1', 'applied_eng-1'],
    ['https://example.com/acme', null],
    ['not a token', null],
]);
