<?php

declare(strict_types=1);

use App\Discovery\CompanyLeads;
use App\Discovery\LearnCompanies;
use App\Models\AtsCompany;
use App\Models\CompanyLead;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(fn () => Sleep::fake());

/**
 * Fakes the four hosts. $boards maps "provider/token" to the job titles its board lists (with an optional company
 * name), or to an HTTP status; everything else is 404.
 *
 * @param  array<string, array{titles: list<string>, name?: string}|int>  $boards
 */
function fakeAtsHosts(array $boards): void
{
    Http::fake(function (Request $request) use ($boards) {
        $url = urldecode($request->url());
        $patterns = [
            'greenhouse' => '#boards-api\.greenhouse\.io/v1/boards/([^/]+)/jobs#',
            'ashby' => '#api\.ashbyhq\.com/posting-api/job-board/([^/?]+)#',
            'lever' => '#api\.(?:eu\.)?lever\.co/v0/postings/([^/?]+)#',
            'workable' => '#apply\.workable\.com/api/v1/widget/accounts/([^/?]+)#',
        ];
        foreach ($patterns as $provider => $pattern) {
            if (preg_match($pattern, $url, $m) !== 1) {
                continue;
            }
            $board = $boards["{$provider}/{$m[1]}"] ?? 404;
            if (is_int($board)) {
                return Http::response([], $board);
            }
            $n = 0;
            $jobs = array_map(function (string $title) use ($provider, $board, &$n) {
                $n++;

                return match ($provider) {
                    'greenhouse' => ['id' => $n, 'absolute_url' => "https://x.test/{$n}", 'title' => $title,
                        'company_name' => $board['name'] ?? null],
                    'ashby' => ['id' => "a{$n}", 'title' => $title, 'jobUrl' => "https://x.test/{$n}",
                        'isListed' => true],
                    'lever' => ['id' => "l{$n}", 'text' => $title, 'hostedUrl' => "https://x.test/{$n}",
                        'categories' => []],
                    'workable' => ['title' => $title, 'shortcode' => "W{$n}", 'telecommuting' => true],
                };
            }, $board['titles']);

            return Http::response(match ($provider) {
                'lever' => $jobs,
                'workable' => ['name' => $board['name'] ?? '', 'jobs' => $jobs],
                default => ['jobs' => $jobs],
            });
        }

        return Http::response([], 404);
    });
}

/**
 * @param  list<string>  $hints
 * @param  list<array{provider: string, token: string}>  $links
 */
function lead(
    string $name, string $title = 'Senior Software Engineer', array $hints = [], array $links = [],
): CompanyLead {
    return CompanyLead::create([
        'name_key' => CompanyLeads::key($name), 'name' => $name, 'title' => $title,
        'hints' => $hints, 'links' => $links,
    ]);
}

it('adds the board a posting linked to', function () {
    fakeAtsHosts(['ashby/mastra' => ['titles' => ['Founding Engineer']]]);
    $lead = lead('Mastra', links: [['provider' => 'ashby', 'token' => 'mastra']]);

    expect(app(LearnCompanies::class)->run(20))->toBe(['tried' => 1, 'found' => 1, 'skipped' => []]);

    expect(AtsCompany::sole())->provider->toBe('ashby')->token->toBe('mastra')->origin->toBe(AtsCompany::LEARNED)
        ->enabled->toBeTrue()
        ->and($lead->fresh())->status->toBe(CompanyLead::FOUND)->provider->toBe('ashby')->token->toBe('mastra')
        ->tried_at->not->toBeNull();
});

it('adds a guessed board that lists the job the company was seen with', function () {
    fakeAtsHosts(['ashby/trm-labs' => ['titles' => ['Data Scientist', 'Senior Software Engineer']]]);
    lead('TRM Labs', hints: ['trm-labs']);

    app(LearnCompanies::class)->run(20);

    expect(AtsCompany::sole())->provider->toBe('ashby')->token->toBe('trm-labs')->name->toBe('TRM Labs');
});

it('adds a guessed board that gives the same company name, whatever it lists', function () {
    fakeAtsHosts(['greenhouse/hackthebox' => ['titles' => ['Sales Lead'], 'name' => 'Hack The Box Ltd']]);
    lead('Hack The Box');

    app(LearnCompanies::class)->run(20);

    expect(AtsCompany::sole())->provider->toBe('greenhouse')->token->toBe('hackthebox')
        ->name->toBe('Hack The Box Ltd');
});

it('never guesses on Workable, which blocks after a few requests', function () {
    fakeAtsHosts(['workable/acme' => ['titles' => ['Senior Software Engineer'], 'name' => 'Acme']]);
    $lead = lead('Acme');

    app(LearnCompanies::class)->run(20);

    expect(AtsCompany::count())->toBe(0)->and($lead->fresh()->status)->toBe(CompanyLead::MISSING);
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'workable'));
});

it('leaves out a guessed board that belongs to another company', function () {
    fakeAtsHosts(['ashby/novel' => ['titles' => ['Nurse Practitioner']]]);
    $lead = lead('Novel', 'Backend Engineer');

    expect(app(LearnCompanies::class)->run(20))->toBe(['tried' => 1, 'found' => 0, 'skipped' => []]);

    expect(AtsCompany::count())->toBe(0)->and($lead->fresh()->status)->toBe(CompanyLead::MISSING);
});

it('leaves a host that limits requests alone for the run, and tries its companies again next time', function () {
    fakeAtsHosts(['workable/acme' => 429, 'workable/other' => ['titles' => []],
        'greenhouse/zeta' => ['titles' => ['Senior Software Engineer']]]);
    $acme = lead('Acme', links: [['provider' => 'workable', 'token' => 'acme']]);
    $other = lead('Other Co', links: [['provider' => 'workable', 'token' => 'other']]);
    lead('Zeta');

    expect(app(LearnCompanies::class)->run(20))->toBe(['tried' => 1, 'found' => 1, 'skipped' => ['workable']]);

    expect($acme->fresh())->status->toBe(CompanyLead::PENDING)->tried_at->toBeNull()
        ->and($other->fresh()->status)->toBe(CompanyLead::PENDING)
        ->and(AtsCompany::sole()->token)->toBe('zeta');
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'accounts/other'));
});

it('leaves a board already on a list as it is, even when the owner switched it off', function () {
    AtsCompany::create(['provider' => 'greenhouse', 'token' => 'canonical', 'name' => 'Canonical', 'enabled' => false]);
    fakeAtsHosts(['greenhouse/canonical' => ['titles' => ['Senior Software Engineer']]]);
    $lead = lead('Canonical UK', hints: ['canonical']);

    app(LearnCompanies::class)->run(20);

    expect(AtsCompany::sole())->enabled->toBeFalse()->origin->toBe(AtsCompany::DEFAULT)
        ->and($lead->fresh()->status)->toBe(CompanyLead::FOUND);
});

it('tries the oldest waiting companies first, up to the limit', function () {
    fakeAtsHosts([]);
    $this->travelTo(now()->subHour());
    $first = lead('First Company');
    $this->travelBack();
    $second = lead('Second Company');
    $third = lead('Third Company');
    $second->update(['created_at' => now()->subMinutes(30)]);

    expect(app(LearnCompanies::class)->run(2)['tried'])->toBe(2);

    expect($first->fresh()->status)->toBe(CompanyLead::MISSING)
        ->and($second->fresh()->status)->toBe(CompanyLead::MISSING)
        ->and($third->fresh()->status)->toBe(CompanyLead::PENDING);
});
