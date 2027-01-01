<?php

declare(strict_types=1);

use App\Discovery\CompanyLeads;
use App\Discovery\LearnCompanies;
use App\Discovery\OwnPostings;
use App\Models\AtsCompany;
use App\Models\Company;
use App\Models\CompanyLead;
use App\Models\JobPosting;
use App\Models\Profile;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    Profile::current()->update(['residence_country' => 'RS']);
});

/**
 * Greenhouse boards by token: the titles each lists (job ids from 1, "Remote"), or the status it answers with.
 * Every other address answers 404.
 *
 * @param  array<string, list<string>|int>  $boards
 */
function fakeOwnBoards(array $boards): void
{
    Http::fake(function (Request $request) use ($boards) {
        if (preg_match('#boards-api\.greenhouse\.io/v1/boards/([^/]+)/jobs(?:/(\d+))?#', $request->url(), $m) !== 1) {
            return Http::response([], 404);
        }
        $board = $boards[$m[1]] ?? 404;
        if (is_int($board)) {
            return Http::response([], $board);
        }
        $jobs = array_map(fn (string $title, int $i) => ['id' => $i + 1, 'title' => $title,
            'absolute_url' => "https://job-boards.greenhouse.io/{$m[1]}/jobs/".($i + 1),
            'location' => ['name' => 'Remote'], 'first_published' => '2026-12-20T10:00:00-05:00',
        ], $board, array_keys($board));
        $id = (int) ($m[2] ?? 0);

        return Http::response($id > 0 ? ($jobs[$id - 1] ?? []) : ['jobs' => $jobs]);
    });
}

/** @param  array<model-property<JobPosting>, mixed>  $extra */
function blockedJob(string $company = 'Acme', string $title = 'Security Engineer', array $extra = []): JobPosting
{
    return JobPosting::create([
        'source' => 'himalayas', 'url' => 'https://himalayas.app/companies/acme/jobs/'.Str::slug($title),
        'title' => $title, 'company_id' => Company::findOrCreateByName($company)->id,
        'description' => 'Work on our platform.', 'allowed_countries' => ['Spain'], ...$extra,
    ]);
}

function ownPostings(int $limit = 10): array
{
    return (new OwnPostings(new LearnCompanies))->run($limit);
}

it('adds the company\'s own posting to a job a board won\'t let the owner apply to', function () {
    fakeOwnBoards(['acme' => ['Backend Engineer', 'Security Engineer']]);
    $job = blockedJob();

    expect(ownPostings())->toBe(['checked' => 1, 'found' => 1]);

    $job->refresh();
    expect($job->also_seen)->toBe([['source' => 'greenhouse', 'url' => 'https://job-boards.greenhouse.io/acme/jobs/2',
        'location' => 'Remote']])
        ->and($job->own_posting_checked_at)->not->toBeNull()
        ->and(AtsCompany::sole()->only('provider', 'token', 'origin'))
        ->toBe(['provider' => 'greenhouse', 'token' => 'acme', 'origin' => AtsCompany::LEARNED]);
});

it('guesses a board named like a company\'s site without its web ending', function () {
    fakeOwnBoards(['chess' => ['Security Engineer']]);
    $job = blockedJob('Chess.com');

    ownPostings();

    expect($job->refresh()->also_seen[0]['url'] ?? null)->toBe('https://job-boards.greenhouse.io/chess/jobs/1');
});

it('uses a company already on a list without guessing', function () {
    AtsCompany::create(['provider' => 'greenhouse', 'token' => 'acmehq', 'name' => 'Acme']);
    fakeOwnBoards(['acmehq' => ['Security Engineer']]);
    blockedJob();

    ownPostings();

    Http::assertSentCount(2); // the board's list, then the job's details
    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/boards/acmehq/jobs'));
});

it('uses the board a lead already found', function () {
    CompanyLead::create(['name_key' => CompanyLeads::key('Acme'), 'name' => 'Acme', 'title' => 'Engineer',
        'hints' => [], 'links' => [], 'status' => CompanyLead::FOUND, 'provider' => 'greenhouse', 'token' => 'acmehq']);
    fakeOwnBoards(['acmehq' => ['Security Engineer']]);
    $job = blockedJob();

    ownPostings();

    expect($job->refresh()->also_seen[0]['url'] ?? null)->toBe('https://job-boards.greenhouse.io/acmehq/jobs/1');
});

it('marks a waiting lead found when it finds the board', function () {
    CompanyLead::create(['name_key' => CompanyLeads::key('Acme'), 'name' => 'Acme', 'title' => 'Engineer',
        'hints' => [], 'links' => []]);
    fakeOwnBoards(['acme' => ['Security Engineer']]);
    blockedJob();

    ownPostings();

    expect(CompanyLead::sole()->only('status', 'provider', 'token'))
        ->toBe(['status' => CompanyLead::FOUND, 'provider' => 'greenhouse', 'token' => 'acme']);
});

it('marks the job looked up when there is no board or no such job', function (array $boards) {
    fakeOwnBoards($boards);
    $job = blockedJob();

    expect(ownPostings())->toBe(['checked' => 1, 'found' => 0])
        ->and($job->refresh()->own_posting_checked_at)->not->toBeNull()
        ->and($job->also_seen)->toBeNull();
})->with([
    'no board' => [[]],
    'no such job' => [['acme' => ['Backend Engineer']]],
]);

it('leaves the job for the next run when the host limits', function () {
    AtsCompany::create(['provider' => 'greenhouse', 'token' => 'acme', 'name' => 'Acme']);
    fakeOwnBoards(['acme' => 429]);
    $job = blockedJob();

    expect(ownPostings())->toBe(['checked' => 0, 'found' => 0])
        ->and($job->refresh()->own_posting_checked_at)->toBeNull();
});

it('looks a company up once for two of its jobs', function () {
    fakeOwnBoards(['acme' => ['Security Engineer', 'Platform Engineer']]);
    blockedJob();
    blockedJob(title: 'Platform Engineer');

    expect(ownPostings())->toBe(['checked' => 2, 'found' => 2]);

    // one probe while guessing, then one list read per job: a second lookup would probe again
    $lists = collect(Http::recorded())->filter(fn (array $pair) => str_ends_with($pair[0]->url(), '/boards/acme/jobs'));
    expect($lists)->toHaveCount(3);
});

it('skips jobs the owner can apply to, skipped or closed jobs, and jobs with a free link', function (array $extra) {
    fakeOwnBoards(['acme' => ['Security Engineer']]);
    blockedJob(extra: $extra);

    expect(ownPostings())->toBe(['checked' => 0, 'found' => 0]);
    Http::assertNothingSent();
})->with([
    'open to the owner' => [['allowed_countries' => ['Spain', 'Serbia']]],
    'no country limit' => [['allowed_countries' => null]],
    'skipped' => [['skip_reason' => 'keyword']],
    'closed' => [['stage' => 'closed']],
    'applied' => [['stage' => 'applied']],
    'free link' => [['also_seen' => [['source' => 'remotive', 'url' => 'https://remotive.com/1']]]],
    'looked up' => [['own_posting_checked_at' => now()]],
]);

it('adds nothing twice', function () {
    fakeOwnBoards(['acme' => ['Security Engineer']]);
    $job = blockedJob(extra: ['also_seen' => [['source' => 'himalayas',
        'url' => 'https://job-boards.greenhouse.io/acme/jobs/1']]]);

    expect(ownPostings())->toBe(['checked' => 1, 'found' => 0])
        ->and($job->refresh()->also_seen)->toHaveCount(1);
});

it('looks up at most the limit', function () {
    fakeOwnBoards(['acme' => ['Security Engineer', 'Platform Engineer']]);
    blockedJob();
    blockedJob(title: 'Platform Engineer');

    expect(ownPostings(1))->toBe(['checked' => 1, 'found' => 1]);
});
