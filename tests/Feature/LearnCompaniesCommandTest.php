<?php

declare(strict_types=1);

use App\Discovery\CompanyLeads;
use App\Models\AtsCompany;
use App\Models\Company;
use App\Models\CompanyLead;
use App\Models\JobPosting;
use App\Models\Profile;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(fn () => Sleep::fake());

function linkedLead(string $token): CompanyLead
{
    return CompanyLead::create(['name_key' => CompanyLeads::key($token), 'name' => $token, 'title' => 'Engineer',
        'hints' => [], 'links' => [['provider' => 'ashby', 'token' => $token]]]);
}

it('looks for the boards of waiting companies and says what it found', function () {
    Http::fake(['api.ashbyhq.com/*' => Http::response(['jobs' => []])]);
    linkedLead('mastra');

    $this->artisan('ats:learn')->expectsOutput('Tried 1 companies, found 1.'
        .' Looked up 0 jobs a board won\'t let you apply to, found 0 on the company\'s own board.')->assertSuccessful();

    expect(AtsCompany::sole()->origin)->toBe(AtsCompany::LEARNED);
});

it('says which hosts were left alone for limiting requests', function () {
    Http::fake(['api.ashbyhq.com/*' => Http::response([], 429)]);
    linkedLead('mastra');

    $this->artisan('ats:learn')
        ->expectsOutput('Tried 0 companies, found 0. Looked up 0 jobs a board won\'t let you apply to, found 0 on the '
            .'company\'s own board. Left for the next run, limiting requests: ashby.')
        ->assertSuccessful();
});

it('looks for the company\'s own posting of jobs a board won\'t let the owner apply to', function () {
    Profile::current()->update(['residence_country' => 'RS']);
    AtsCompany::create(['provider' => 'ashby', 'token' => 'acme', 'name' => 'Acme']);
    Http::fake(['api.ashbyhq.com/*' => Http::response(['jobs' => [['id' => 'a1', 'title' => 'Security Engineer',
        'jobUrl' => 'https://jobs.ashbyhq.com/acme/a1', 'isListed' => true, 'location' => 'Remote']]])]);
    JobPosting::create(['source' => 'himalayas', 'url' => 'https://himalayas.app/j/1', 'title' => 'Security Engineer',
        'company_id' => Company::findOrCreateByName('Acme')->id, 'allowed_countries' => ['Spain'],
        'description' => 'x']);

    $this->artisan('ats:learn')->expectsOutput('Tried 0 companies, found 0. Looked up 1 jobs a board won\'t let you '
        .'apply to, found 1 on the company\'s own board.')->assertSuccessful();
});

it('does nothing when learning companies is switched off', function () {
    config(['services.ats.learn' => false]);
    Http::fake();
    linkedLead('mastra');

    $this->artisan('ats:learn')->expectsOutput('Learning companies is switched off.')->assertSuccessful();

    Http::assertNothingSent();
});

it('runs half a cycle after discovery', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains((string) $e->command, 'ats:learn'));

    expect($event)->not->toBeNull()->and($event->expression)->toStartWith('47 */');
});
