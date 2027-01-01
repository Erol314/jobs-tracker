<?php

declare(strict_types=1);

use App\Discovery\Boards;
use App\Discovery\Boards\Arbeitnow;
use App\Discovery\Boards\Himalayas;
use App\Discovery\Boards\RemoteOk;
use App\Discovery\Boards\Remotive;
use App\Discovery\Countries;
use App\Discovery\Discovery;
use App\Discovery\FoundPosting;
use App\Discovery\Html;
use App\Enums\AssessmentStatus;
use App\Enums\DescriptionFormat;
use App\Enums\SkipReason;
use App\Jobs\DiscoverJobs;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\JobBoard;
use App\Models\JobPosting;
use App\Models\Profile;
use App\Models\User;
use Carbon\CarbonInterval;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia as Assert;

function remotiveJob(int $id, string $title, string $company = 'Acme', string $description = '<p>We use PHP and Laravel.</p>'): array
{
    return ['id' => $id, 'url' => "https://remotive.com/remote-jobs/{$id}", 'title' => $title, 'company_name' => $company,
        'candidate_required_location' => 'Europe', 'description' => $description, 'publication_date' => '2026-12-20T10:00:00', 'tags' => []];
}

function fakeRemotive(array $jobs): void
{
    Http::fake(['remotive.com/*' => Http::response(['job-count' => count($jobs), 'jobs' => $jobs])]);
}

beforeEach(function () {
    Queue::fake();
    Sleep::fake(syncWithCarbon: true);
    Profile::current()->update(['residence_country' => 'RS', 'must_have_keywords' => ['php', 'laravel'], 'must_not_keywords' => ['wordpress']]);
});

it('stores matching postings, drops other trades, and queues checks', function () {
    fakeRemotive([
        remotiveJob(1, 'Senior Laravel Developer'),
        remotiveJob(2, 'Nurse', 'Clinic', '<p>Night shifts</p>'),
        remotiveJob(3, 'PHPStorm evangelist', 'JetBrains', '<p>Talk about PHPStorm</p>'),
    ]);

    $r = app(Discovery::class)->run(new Remotive);

    expect($r)->toBe(['found' => 3, 'matched' => 1, 'added' => 1, 'pages' => null]);
    $job = JobPosting::sole();
    expect($job->source)->toBe('remotive')
        ->and($job->external_id)->toBe('1')
        ->and($job->company->name)->toBe('Acme')
        ->and($job->location_text)->toBe('Remote (Europe)')
        ->and($job->description)->toBe('We use PHP and Laravel.')
        ->and($job->description_format)->toBe(DescriptionFormat::Markdown)
        ->and($job->assessments()->sole()->status)->toBe(AssessmentStatus::Waiting);
    expect(JobBoard::for('remotive'))->last_found->toBe(3)->last_matched->toBe(1)->last_added->toBe(1)->last_error->toBeNull();
});

it('does not store a posting twice and links the same job from another board', function () {
    fakeRemotive([remotiveJob(1, 'Senior Laravel Developer')]);
    app(Discovery::class)->run(new Remotive);
    $second = app(Discovery::class)->run(new Remotive);

    Http::fake(['remoteok.com/*' => Http::response([
        ['legal' => 'notice'],
        ['id' => '77', 'url' => 'https://remoteOK.com/remote-jobs/77', 'position' => 'Senior Laravel Developer', 'company' => 'ACME',
            'location' => '', 'description' => 'PHP', 'epoch' => 1797782429, 'tags' => ['php']],
    ])]);
    app(Discovery::class)->run(new RemoteOk);

    expect($second['added'])->toBe(0)
        ->and(JobPosting::count())->toBe(1)
        ->and(JobPosting::sole()->also_seen)->toBe([['source' => 'remoteok', 'url' => 'https://remoteOK.com/remote-jobs/77']]);
});

function longDescription(string $role): string
{
    $about = 'Our company builds the internal systems our production facilities run on, where software, physical '
        .'operations and hardware meet, and we are a fast growing global team working toward great brands.';

    return "<p>{$role}</p><p>{$about}</p>";
}

it('links the same job from another board under a new company name and a longer title', function () {
    $role = 'You will design and implement backend systems in PHP and Laravel for production workflows, quality '
        .'inspection, order flows, shift scheduling, time tracking and productivity analytics, and develop frontend '
        .'interfaces and data visualisations for operators and managers on the production floor every day.';
    fakeRemotive([remotiveJob(1, 'Staff Full Stack Engineer – Production team (remote within Europe)', 'FYUL',
        longDescription($role).'<p>Originally posted on Remotive</p>')]);
    app(Discovery::class)->run(new Remotive);

    Http::fake(['remoteok.com/*' => Http::response([
        ['legal' => 'notice'],
        ['id' => '77', 'url' => 'https://remoteok.com/remote-jobs/77',
            'position' => 'Staff Full Stack Engineer - Production team', 'company' => 'Printful', 'location' => '',
            'description' => '<h2>'.longDescription($role).'</h2>', 'epoch' => 1797782429, 'tags' => ['php']],
    ])]);
    app(Discovery::class)->run(new RemoteOk);

    expect(JobPosting::count())->toBe(1)
        ->and(JobPosting::sole()->also_seen)
        ->toBe([['source' => 'remoteok', 'url' => 'https://remoteok.com/remote-jobs/77']]);
});

it('keeps jobs from one company apart when only the blurb is shared or the brackets differ', function () {
    $backend = 'You will design and implement backend systems in PHP and Laravel for production workflows, quality '
        .'inspection and order flows, and keep our message queues and databases fast and reliable for the whole team.';
    $manager = 'You will lead a team of eight engineers working with PHP and Laravel, run hiring, plan the roadmap '
        .'with product managers, coach people in weekly one to ones and own delivery of the anti fraud platform.';
    fakeRemotive([
        remotiveJob(1, 'Engineering Manager', 'Acme', longDescription($backend)),
        remotiveJob(2, 'Engineering Manager - Anti-Fraud', 'Acme', longDescription($manager)),
        remotiveJob(3, 'Presales Engineer (German speaker)', 'Acme', longDescription($backend)),
        remotiveJob(4, 'Presales Engineer (French speaker)', 'Acme', longDescription($backend)),
    ]);

    app(Discovery::class)->run(new Remotive);

    expect(JobPosting::count())->toBe(4);
});

it('files must-not keywords and companies known not to hire you as auto-skipped, without a check', function () {
    $blocked = Company::findOrCreateByName('Germany Only GmbH');
    $blocked->hiringFacts()->create(['country' => 'RS', 'can_hire' => false, 'source' => 'claude', 'learned_at' => now()->subDays(10)]);
    $stale = Company::findOrCreateByName('Changed Mind Ltd');
    $stale->hiringFacts()->create(['country' => 'RS', 'can_hire' => false, 'source' => 'claude', 'learned_at' => now()->subDays(200)]);
    fakeRemotive([
        remotiveJob(1, 'PHP developer for WordPress plugins', 'Agency'),
        remotiveJob(2, 'Laravel developer', 'Germany Only GmbH'),
        remotiveJob(3, 'Laravel developer', 'Changed Mind Ltd'),
    ]);

    app(Discovery::class)->run(new Remotive);

    $byId = JobPosting::all()->keyBy('external_id');
    expect($byId['1']->skip_reason)->toBe(SkipReason::Keyword)
        ->and($byId['2']->skip_reason)->toBe(SkipReason::CompanyFact)
        ->and($byId['3']->skip_reason)->toBeNull()
        ->and($byId['1']->assessments()->exists())->toBeFalse()
        ->and($byId['3']->assessments()->exists())->toBeTrue();
});

it('does not store jobs from a blocked company, and finds them again once it is unblocked', function () {
    $company = Company::findOrCreateByName('Spammy Recruiters');
    $company->block();
    fakeRemotive([remotiveJob(1, 'Laravel developer', 'Spammy  recruiters '), remotiveJob(2, 'Laravel developer')]);

    $r = app(Discovery::class)->run(new Remotive);

    expect($r['added'])->toBe(1)->and(JobPosting::pluck('external_id')->all())->toBe(['2']);

    $company->unblock();
    app(Discovery::class)->run(new Remotive);

    expect(JobPosting::where('company_id', $company->id)->count())->toBe(1);
});

it('files a keyword only in the description as a passing mention, without a check', function () {
    fakeRemotive([
        remotiveJob(1, 'Presales Engineer', 'Twilio', '<p>Our SDKs: PHP, Java, Go.</p>'),
        [...remotiveJob(2, 'Backend Engineer', 'Acme'), 'tags' => ['php']],
        remotiveJob(3, 'Senior Laravel Developer', 'Beta'),
    ]);

    app(Discovery::class)->run(new Remotive);

    $byId = JobPosting::all()->keyBy('external_id');
    expect($byId['1']->skip_reason)->toBe(SkipReason::KeywordInDescription)
        ->and($byId['1']->assessments()->exists())->toBeFalse()
        ->and($byId['2']->skip_reason)->toBeNull()
        ->and($byId['3']->skip_reason)->toBeNull();
});

it('keeps description matches from a board that searched by keyword', function () {
    Http::fake(['himalayas.app/*' => Http::response(['jobs' => [himalayasJob('1', 'Backend Engineer', [])]])]);

    app(Discovery::class)->run(new Himalayas);

    expect(JobPosting::sole()->skip_reason)->toBeNull();
});

it('stores jobs named after a keyword before passing mentions when the run is full', function () {
    fakeRemotive([
        ...collect(range(1, Discovery::MAX_NEW))->map(fn ($i) => [...remotiveJob($i, "Account manager {$i}", "Co {$i}"),
            'publication_date' => now()->subHours($i)->toIso8601String()])->all(),
        [...remotiveJob(99, 'Laravel developer', 'Old Co'), 'publication_date' => now()->subDays(5)->toIso8601String()],
    ]);

    app(Discovery::class)->run(new Remotive);

    expect(JobPosting::where('external_id', '99')->sole()->skip_reason)->toBeNull()
        ->and(JobPosting::where('external_id', (string) Discovery::MAX_NEW)->exists())->toBeFalse();
});

it('checks a skipped job once the owner moves it back to the inbox', function () {
    fakeRemotive([remotiveJob(1, 'PHP developer for WordPress plugins')]);
    app(Discovery::class)->run(new Remotive);
    $job = JobPosting::sole();

    $this->actingAs(User::factory()->create())->post("/jobs/{$job->id}/override");

    expect($job->fresh()->skip_reason)->toBeNull()->and($job->assessments()->count())->toBe(1);
});

it('adds at most the per-run limit, newest first', function () {
    fakeRemotive(collect(range(1, Discovery::MAX_NEW + 5))->map(fn ($i) => [...remotiveJob($i, "Laravel dev {$i}", "Co {$i}"),
        'publication_date' => now()->subHours($i)->toIso8601String()])->all());

    $r = app(Discovery::class)->run(new Remotive);

    expect($r['added'])->toBe(Discovery::MAX_NEW)
        ->and(JobPosting::where('external_id', '1')->exists())->toBeTrue()
        ->and(JobPosting::where('external_id', (string) (Discovery::MAX_NEW + 5))->exists())->toBeFalse();
});

it('leaves matches over the per-run limit for the next run', function () {
    fakeRemotive(collect(range(1, Discovery::MAX_NEW + 5))->map(fn ($i) => [
        ...remotiveJob($i, "Laravel dev {$i}", "Co {$i}"), 'publication_date' => now()->subHours($i)->toIso8601String(),
    ])->all());

    app(Discovery::class)->run(new Remotive);
    $second = app(Discovery::class)->run(new Remotive);

    expect($second['added'])->toBe(5)->and(JobPosting::count())->toBe(Discovery::MAX_NEW + 5);
});

it('refuses to run without must-have keywords and records errors on the board', function () {
    Profile::current()->update(['must_have_keywords' => []]);
    expect(fn () => app(Discovery::class)->run(new Remotive))->toThrow(RuntimeException::class);
    expect(JobBoard::for('remotive')->last_error)->toContain('must-have keywords');

    Profile::current()->update(['must_have_keywords' => ['php']]);
    Http::fake(['remotive.com/*' => Http::response('down', 503)]);
    expect(fn () => app(Discovery::class)->run(new Remotive))->toThrow(Exception::class);
    expect(JobBoard::for('remotive')->last_error)->not->toBeNull();
});

it('reads each board\'s API format', function () {
    Http::fake([
        'himalayas.app/*' => Http::response(['jobs' => [[
            'guid' => 'https://himalayas.app/companies/x/jobs/1', 'applicationLink' => 'https://himalayas.app/companies/x/jobs/1',
            'title' => 'Laravel Engineer', 'companyName' => 'X', 'companySlug' => 'micro1',
            'locationRestrictions' => ['Romania', 'Serbia'],
            'description' => '<ul><li>PHP</li><li>Vue</li></ul>', 'pubDate' => 1797858300, 'categories' => ['Backend'],
        ]]]),
        'www.arbeitnow.com/*' => Http::response(['data' => [[
            'slug' => 'laravel-dev-berlin', 'url' => 'https://www.arbeitnow.com/jobs/companies/y/laravel-dev-berlin', 'title' => 'Laravel Dev',
            'company_name' => 'Y', 'location' => 'Berlin', 'remote' => true, 'description' => '&lt;p&gt;PHP &amp;amp; Laravel&lt;/p&gt;',
            'created_at' => 1797879329, 'tags' => ['PHP'], 'job_types' => ['full time'],
        ]]]),
    ]);

    [$h] = (new Himalayas)->fetch(['laravel']);
    [$a] = (new Arbeitnow)->fetch([]);

    expect($h->location)->toBe('Remote (Romania, Serbia)')->and($h->description)->toBe("- PHP\n- Vue")
        ->and($h->postedAt->timestamp)->toBe(1797858300)->and($h->companyHints)->toBe(['micro1'])
        ->and($a->companyHints)->toBe([])
        ->and($a->location)->toBe('Berlin (remote)')->and($a->description)->toBe('PHP & Laravel')
        ->and($a->tags)->toBe(['PHP', 'full time']);
    Http::assertSent(
        fn (Request $req) => str_contains($req->url(), 'himalayas.app/jobs/api/search?q=laravel&sort=recent&page=1')
    );
});

it('turns HTML into Markdown', function () {
    expect(Html::toMarkdown('<h2>About</h2><p>We&nbsp;build <b>apps</b>.</p><ul><li>PHP</li></ul><script>x()</script>'))
        ->toBe("## About\n\nWe build **apps**.\n\n- PHP");
});

it('shows the sources page and lets the owner fetch now or turn a board off', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/sources')->assertInertia(fn (Assert $page) => $page->component('Sources/Index')
        ->has('boards', count(Boards::all()))->where('boards.0.key', 'himalayas')->where('keywords', ['php', 'laravel']));

    $this->post('/sources/remotive/run')->assertRedirect();
    Queue::assertPushed(DiscoverJobs::class, fn (DiscoverJobs $job) => $job->board === 'remotive');

    $this->patch('/sources/remotive', ['enabled' => false]);
    expect(JobBoard::for('remotive')->enabled)->toBeFalse();
    $this->post('/sources/nope/run')->assertStatus(500);
});

it('fetches from all boards that are on and idle with one press', function () {
    Queue::fake();
    JobBoard::for('remotive')->update(['enabled' => true]);
    JobBoard::for('arbeitnow')->update(['enabled' => false]);
    JobBoard::for('remoteok')->update(['enabled' => true]);
    JobBoard::for('remoteok')->setStatus(JobBoard::RUNNING, 'Downloading', 10);

    $this->actingAs(User::factory()->create())->post('/sources/run')->assertRedirect();

    $fetched = Queue::pushed(DiscoverJobs::class)->pluck('board');
    expect($fetched)->toContain('remotive')->not->toContain('arbeitnow')->not->toContain('remoteok');
});

it('leaves out of "Fetch all" the boards fetched within the schedule cycle, but tries a failed one again', function () {
    Queue::fake();
    $ran = fn (string $key, int $hoursAgo, ?string $error = null) => JobBoard::for($key)
        ->update(['last_run_at' => now()->subHours($hoursAgo), 'last_error' => $error]);
    $ran('remotive', 2);
    $ran('arbeitnow', JobBoard::EVERY_HOURS + 1);
    $ran('remoteok', 1, 'Remote OK answered 503 Service Unavailable.');

    $this->actingAs(User::factory()->create())->post('/sources/run')->assertRedirect()
        ->assertInertiaFlash('toast.message',
            'Fetching '.(count(Boards::all()) - 1).' boards. 1 fetched in the last 6 hours was left out.');

    $fetched = Queue::pushed(DiscoverJobs::class)->pluck('board');
    expect($fetched)->not->toContain('remotive')->toContain('arbeitnow')->toContain('remoteok');
    $this->post('/sources/remotive/run'); // its own button still fetches it
    Queue::assertPushed(DiscoverJobs::class, fn (DiscoverJobs $job) => $job->board === 'remotive');
});

it('says so when every board was fetched within the schedule cycle', function () {
    Queue::fake();
    foreach (array_keys(Boards::all()) as $key) {
        JobBoard::for($key)->update(['last_run_at' => now()->subHour()]);
    }

    $this->actingAs(User::factory()->create())->post('/sources/run')
        ->assertInertiaFlash('toast.type', 'info');
    Queue::assertNothingPushed();
});

it('fetches the boards on the same cycle that "Fetch all" waits for', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains((string) $e->command, 'jobs:discover'));

    expect($event?->expression)->toBe('17 */'.JobBoard::EVERY_HOURS.' * * *')->and(JobBoard::EVERY_HOURS)->toBe(6);
});

it('queues every enabled board on schedule', function () {
    JobBoard::for('arbeitnow')->update(['enabled' => false]);

    $this->artisan('jobs:discover')->assertSuccessful();

    Queue::assertPushed(DiscoverJobs::class, count(Boards::all()) - 1);
    Queue::assertNotPushed(DiscoverJobs::class, fn (DiscoverJobs $job) => $job->board === 'arbeitnow');
});

it('shows a fetch as queued, then running with its steps, then idle', function () {
    $this->actingAs(User::factory()->create());

    $this->post('/sources/remotive/run');
    $state = JobBoard::for('remotive');
    expect($state->status)->toBe(JobBoard::QUEUED)->and($state->progress['step'])->toBe('Waiting for the queue worker');

    $this->travel(30)->seconds();
    $this->get('/sources')->assertInertia(fn (Assert $page) => $page
        ->where('boards.1.status', 'queued')->where('boards.1.worker_missing', true));

    $steps = [];
    JobBoard::updated(function (JobBoard $b) use (&$steps) {
        if ($b->wasChanged('progress') && $b->progress !== null) {
            $steps[] = $b->progress['step'];
        }
    });
    fakeRemotive([remotiveJob(1, 'Laravel developer')]);
    app(Discovery::class)->run(new Remotive);

    expect($steps)->toContain('Downloading the Remotive feed', 'Looking for your keywords in 1 new postings')
        ->and(JobBoard::for('remotive')->status)->toBe(JobBoard::IDLE)
        ->and(JobBoard::for('remotive')->progress)->toBeNull();
});

it('reports each Himalayas search as a step', function () {
    Profile::current()->update(['residence_country' => null]); // one search per keyword
    Http::fake(['himalayas.app/*' => Http::response(['jobs' => []])]);
    $steps = [];

    (new Himalayas)->fetch(['php', 'laravel'], function (string $step, float $fraction) use (&$steps) {
        $steps[] = [$step, $fraction];
    });

    expect($steps)->toBe([
        ['Searching “php” (1 of 2), page 1 · 0 postings so far', 0.0],
        ['Searching “laravel” (2 of 2), page 1 · 0 postings so far', 0.5],
    ]);
});

it('forgets a run that stopped reporting long ago', function () {
    JobBoard::for('remotive')->setStatus(JobBoard::RUNNING, 'Saving', 80);
    $this->travel(15)->minutes();

    expect(JobBoard::for('remotive')->isActive())->toBeFalse();
});

function himalayasJob(string $id, string $title, array $countries): array
{
    return ['guid' => "https://himalayas.app/companies/c{$id}/jobs/{$id}", 'applicationLink' => "https://himalayas.app/companies/c{$id}/jobs/{$id}",
        'title' => $title, 'companyName' => "Company {$id}", 'locationRestrictions' => $countries,
        'description' => '<p>PHP and Laravel</p>', 'pubDate' => 1797858300, 'categories' => []];
}

it('matches country names as boards write them', function (array $allowed, array $codes, ?bool $expected) {
    expect(Countries::allows($allowed, $codes))->toBe($expected);
})->with([
    'own country' => [['Romania', 'Serbia'], ['RS'], true],
    'other countries only' => [['France'], ['RS'], false],
    'ISO long name' => [['Holy See (Vatican City State)', 'France'], ['VA'], true],
    'a region, not a country' => [['Europe'], ['RS'], null],
    'no limit' => [[], ['RS'], null],
    'owner without countries' => [['France'], [], null],
]);

it('does not store remote jobs limited to countries the owner cannot work from', function () {
    Profile::current()->update(['residence_country' => 'RS', 'relocation_countries' => ['DE']]);
    Http::fake(['himalayas.app/*' => Http::response(['jobs' => [
        himalayasJob('1', 'Laravel dev, France only', ['France']),
        himalayasJob('2', 'Laravel dev, Eastern Europe', ['Romania', 'Serbia']),
        himalayasJob('3', 'Laravel dev, Germany', ['Germany']),
        himalayasJob('4', 'Laravel dev, EMEA', ['EMEA']),
    ]])]);

    app(Discovery::class)->run(new Himalayas);

    $skips = JobPosting::orderBy('id')->get()->mapWithKeys(fn ($j) => [$j->title => $j->skip_reason?->value])->all();
    expect($skips)->toBe([
        'Laravel dev, Eastern Europe' => null,
        'Laravel dev, Germany' => null, // they would relocate to Germany
        'Laravel dev, EMEA' => null,    // not a country list: Claude decides
    ])->and(JobPosting::firstWhere('external_id', 'like', '%/2')->allowed_countries)->toBe(['Romania', 'Serbia'])
        ->and(JobBoard::for('himalayas')->last_matched)->toBe(4)->and(JobBoard::for('himalayas')->last_added)->toBe(3);
});

it('re-applies the location rule to saved jobs when the owner changes their countries', function () {
    Profile::current()->update(['residence_country' => null]);
    Http::fake(['himalayas.app/*' => Http::response(['jobs' => [himalayasJob('1', 'Laravel dev, France only', ['France'])]])]);
    app(Discovery::class)->run(new Himalayas);
    $job = JobPosting::sole();
    expect($job->skip_reason)->toBeNull()->and($job->assessments()->sole()->status)->toBe(AssessmentStatus::Waiting);

    $this->actingAs(User::factory()->create())->put('/job-profile', ['residence_country' => 'RS'])->assertSessionHasNoErrors();
    expect($job->fresh()->skip_reason)->toBe(SkipReason::Location)->and($job->assessments()->count())->toBe(0);

    $this->put('/job-profile', ['residence_country' => 'RS', 'relocation_countries' => 'FR']);
    expect($job->fresh()->skip_reason)->toBeNull()->and($job->assessments()->sole()->status)->toBe(AssessmentStatus::Waiting);
});

/** @param  array<int, array<int, array<string, mixed>>>  $pages  page number => jobs; a missing page is empty */
function fakeHimalayasPages(array $pages): void
{
    Http::fake(['himalayas.app/*' => function (Request $request) use ($pages) {
        parse_str(parse_url($request->url(), PHP_URL_QUERY), $q);

        return Http::response(['jobs' => $pages[(int) $q['page']] ?? []]);
    }]);
}

/** @return array<int, array<string, mixed>> twenty jobs numbered from $from, posted $daysAgo days ago */
function himalayasPage(int $from, int $daysAgo = 1): array
{
    return array_map(
        fn (int $n) => [
            ...himalayasJob((string) $n, "Laravel dev {$n}", []),
            'pubDate' => now()->subDays($daysAgo)->timestamp,
        ],
        range($from, $from + 19),
    );
}

it('reads Himalayas page by page, newest first, pausing between requests', function () {
    Profile::current()->update(['residence_country' => null]); // one search per keyword
    fakeHimalayasPages([1 => himalayasPage(1), 2 => himalayasPage(21), 3 => himalayasPage(41)]);

    $found = (new Himalayas)->fetch(['laravel']);

    expect($found)->toHaveCount(60);
    Http::assertSentCount(4); // the empty page 4 ends the search
    Http::assertSent(fn (Request $req) => str_contains($req->url(), 'q=laravel&sort=recent&page=3'));
    Sleep::assertSleptTimes(3);
});

it('searches Himalayas for jobs open to the owner\'s country first, then all of them', function () {
    Profile::current()->update(['residence_country' => 'RS']);
    fakeHimalayasPages([1 => himalayasPage(1)]);

    $steps = [];
    $found = (new Himalayas)->fetch(['php'], function (string $step) use (&$steps) {
        $steps[] = $step;
    });

    expect($found)->toHaveCount(20);
    $urls = Http::recorded()->map(fn (array $pair) => $pair[0]->url())->all();
    expect($urls)->toHaveCount(4) // pages 1 and the empty 2, for each search
        ->and($urls[0])->toContain('q=php&sort=recent&page=1&country=RS')
        ->and($urls[2])->toContain('q=php&sort=recent&page=1')->not->toContain('country=')
        ->and($steps[0])->toStartWith('Searching “php” open to Serbia (1 of 2), page 1');
});

it('searches Himalayas without a country when the owner has none', function () {
    Profile::current()->update(['residence_country' => null]);
    fakeHimalayasPages([]);

    (new Himalayas)->fetch(['php']);

    Http::assertSentCount(1);
    Http::assertNotSent(fn (Request $req) => str_contains($req->url(), 'country='));
});

it('stops a Himalayas search at a page with nothing new', function () {
    Profile::current()->update(['residence_country' => null]); // one search per keyword
    fakeHimalayasPages([1 => himalayasPage(1), 2 => himalayasPage(1), 3 => himalayasPage(41)]);

    expect((new Himalayas)->fetch(['php']))->toHaveCount(20);
    Http::assertSentCount(2);
});

it('reads deeper for a keyword whose first page another keyword already found', function () {
    Profile::current()->update(['residence_country' => null]); // one search per keyword
    fakeHimalayasPages([1 => himalayasPage(1), 2 => himalayasPage(21)]);

    expect((new Himalayas)->fetch(['php', 'laravel']))->toHaveCount(40);
    Http::assertSentCount(6); // pages 1, 2 and the empty 3, for each keyword
});

it('stops a Himalayas search at a page of old jobs', function () {
    Profile::current()->update(['residence_country' => null]); // one search per keyword
    $old = Himalayas::MAX_AGE_DAYS + 5;
    fakeHimalayasPages([1 => himalayasPage(1), 2 => himalayasPage(21, $old), 3 => himalayasPage(41)]);

    expect((new Himalayas)->fetch(['php']))->toHaveCount(40);
    Http::assertSentCount(2);
});

it('stops a Himalayas search at the page limit', function () {
    fakeHimalayasPages(array_combine(range(1, 40), array_map(fn (int $p) => himalayasPage($p * 20), range(1, 40))));

    expect((new Himalayas)->fetch(['php']))->toHaveCount(Himalayas::MAX_PAGES * 20);
});

it('keeps what Himalayas gave when it starts refusing', function () {
    Http::fake(['himalayas.app/*' => Http::sequence()
        ->push(['jobs' => himalayasPage(1)])
        ->push('slow down', 429, ['Retry-After' => '5'])
        ->push('slow down', 429, ['Retry-After' => '5'])]);

    expect((new Himalayas)->fetch(['php', 'laravel']))->toHaveCount(20);
    Http::assertSentCount(3); // page 2 tried twice, waiting as asked, then the run stops
    Sleep::assertSlept(fn (CarbonInterval $d) => $d->totalSeconds === 5.0, 1);
});

it('reports a refusal before anything was read as an error', function () {
    $challenge = Http::response('<html>Just a moment...</html>', 200, ['Content-Type' => 'text/html']);
    Http::fake(['himalayas.app/*' => $challenge]);

    expect(fn () => (new Himalayas)->fetch(['php']))->toThrow(RuntimeException::class, 'Himalayas refused');
});

it('gives up on a long Retry-After at once instead of stalling the run', function () {
    Http::fake(['himalayas.app/*' => Http::response('slow down', 429, ['Retry-After' => '3600'])]);

    expect(fn () => (new Himalayas)->fetch(['php']))->toThrow(RuntimeException::class);
    Http::assertSentCount(1);
});

it('stops reading Himalayas when its time budget is used up', function () {
    Http::fake(['himalayas.app/*' => function (Request $request) {
        parse_str(parse_url($request->url(), PHP_URL_QUERY), $q);
        test()->travel(20)->seconds();

        return Http::response(['jobs' => himalayasPage((int) $q['page'] * 20)]);
    }]);

    $found = (new Himalayas)->fetch(['php', 'laravel']);

    expect(count($found))->toBeLessThan(Himalayas::MAX_PAGES * 20)->toBeGreaterThan(0);
});

it('sends the owner\'s Himalayas API key when one is saved', function () {
    AppSetting::current()->update(['himalayas_api_key' => 'secret-key']);
    fakeHimalayasPages([]);

    (new Himalayas)->fetch(['php']);

    Http::assertSent(fn (Request $req) => $req->hasHeader('Authorization', 'Bearer secret-key'));
});

it('says so when Himalayas stops accepting the saved key', function () {
    AppSetting::current()->update(['himalayas_api_key' => 'revoked']);
    Http::fake(['himalayas.app/*' => Http::response(['error' => 'Invalid API key'], 401)]);

    expect(fn () => (new Himalayas)->fetch(['php']))
        ->toThrow(RuntimeException::class, 'no longer accepts your API key');
});

it('saves a Himalayas key only after Himalayas accepts it, and removes it', function () {
    $this->actingAs(User::factory()->create());
    Http::fake(['himalayas.app/*' => fn (Request $req) => $req->hasHeader('Authorization', 'Bearer good-key')
        ? Http::response(['jobs' => []]) : Http::response(['error' => 'Invalid API key'], 401)]);

    $this->get('/sources')->assertInertia(fn (Assert $page) => $page
        ->where('boards.0.api_key', false)->where('boards.1.api_key', null));

    $this->put('/sources/himalayas/api-key', ['api_key' => 'bad-key'])->assertSessionHasErrors([
        'api_key' => 'Himalayas did not accept this key. Copy the whole key from your API keys page.',
    ]);
    expect(AppSetting::current()->himalayas_api_key)->toBeNull();

    $this->put('/sources/himalayas/api-key', ['api_key' => ' good-key '])->assertSessionHasNoErrors();
    expect(AppSetting::current()->himalayas_api_key)->toBe('good-key')
        ->and(DB::table('app_settings')->value('himalayas_api_key'))->not->toContain('good-key'); // encrypted at rest
    $this->get('/sources')->assertInertia(fn (Assert $page) => $page->where('boards.0.api_key', true));

    $this->delete('/sources/himalayas/api-key');
    expect(AppSetting::current()->himalayas_api_key)->toBeNull();
});

it('does not save a Himalayas key it could not check', function () {
    $this->actingAs(User::factory()->create());
    Http::fake(['himalayas.app/*' => Http::response('down', 503)]);

    $this->put('/sources/himalayas/api-key', ['api_key' => 'some-key'])->assertSessionHasErrors('api_key');
    expect(AppSetting::current()->himalayas_api_key)->toBeNull();
});

it('keeps Remotive and Remote OK postings with a broken optional field, not with a broken required one', function () {
    $warnings = logWarnings();
    fakeRemotive([
        remotiveJob(1, 'PHP Developer'), [...remotiveJob(2, 'PHP Developer'), 'tags' => 'php'],
        [...remotiveJob(3, 'PHP Developer'), 'url' => null],
    ]);
    $remotive = (new Remotive)->fetch([]);
    Http::swap(new Factory);
    Http::fake(['remoteok.com/*' => Http::response([
        ['legal' => 'Notice'],
        [
            'id' => '77', 'url' => 'https://remoteok.com/remote-jobs/77', 'position' => 'PHP Developer',
            'epoch' => 'soon',
        ],
        ['id' => '78', 'url' => 'https://remoteok.com/remote-jobs/78', 'position' => ['PHP Developer']],
    ])]);
    $remoteOk = (new RemoteOk)->fetch([]);

    expect(array_map(fn (FoundPosting $p) => $p->externalId, $remotive))->toBe(['1', '2'])
        ->and(array_map(fn (FoundPosting $p) => $p->externalId, $remoteOk))->toBe(['77'])
        ->and($remoteOk[0]->postedAt)->toBeNull()
        ->and($warnings->getArrayCopy())->toHaveCount(4)
        ->and($warnings[0])->toStartWith('Remotive: posting 1: tags ignored: ')
        ->and($warnings[1])->toStartWith('Remotive: posting 2 left out: url: ')
        ->and($warnings[2])->toStartWith('Remote OK: posting 0: epoch ignored: ')
        ->and($warnings[3])->toStartWith('Remote OK: posting 1 left out: position: ');
});

it('keeps a Himalayas posting with a broken optional field, drops one with a broken required one', function () {
    $warnings = logWarnings();
    Http::fake(['himalayas.app/*' => Http::response(['jobs' => [
        [...himalayasJob('1', 'PHP Developer', []), 'pubDate' => 'today'],
        [...himalayasJob('2', 'PHP Developer', []), 'guid' => null],
    ]])]);

    expect(array_map(fn (FoundPosting $p) => $p->externalId, (new Himalayas)->fetch(['php'])))
        ->toBe(['https://himalayas.app/companies/c1/jobs/1'])
        ->and(array_values(array_unique($warnings->getArrayCopy()))) // once per page read
        ->sequence(
            fn ($w) => $w->toStartWith('Himalayas: posting 0: pubDate ignored: '),
            fn ($w) => $w->toStartWith('Himalayas: posting 1 left out: guid: '),
        );
});
