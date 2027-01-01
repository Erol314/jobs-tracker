<?php

declare(strict_types=1);

use App\Discovery\CompanyLeads;
use App\Models\AtsCompany;
use App\Models\CompanyLead;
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

    $this->artisan('ats:learn')->expectsOutput('Tried 1 companies, found 1.')->assertSuccessful();

    expect(AtsCompany::sole()->origin)->toBe(AtsCompany::LEARNED);
});

it('says which hosts were left alone for limiting requests', function () {
    Http::fake(['api.ashbyhq.com/*' => Http::response([], 429)]);
    linkedLead('mastra');

    $this->artisan('ats:learn')
        ->expectsOutput('Tried 0 companies, found 0. Left for the next run, limiting requests: ashby.')
        ->assertSuccessful();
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
