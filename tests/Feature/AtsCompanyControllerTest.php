<?php

declare(strict_types=1);

use App\Models\AtsCompany;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('adds a company by board URL after checking it exists', function () {
    Http::fake([
        'boards-api.greenhouse.io/v1/boards/acme/*' => Http::response(['jobs' => [[
            'id' => 1, 'title' => 'Developer', 'absolute_url' => 'https://job-boards.greenhouse.io/acme/jobs/1',
            'company_name' => 'Acme Corp',
        ]]]),
    ]);

    $this->post('/sources/greenhouse/companies', ['input' => 'https://job-boards.greenhouse.io/acme/jobs/1'])
        ->assertRedirect()->assertSessionHasNoErrors();

    $c = AtsCompany::sole();
    expect($c->only(['provider', 'token', 'name', 'origin', 'enabled']))
        ->toBe([
            'provider' => 'greenhouse', 'token' => 'acme', 'name' => 'Acme Corp', 'origin' => 'user', 'enabled' => true,
        ]);
});

it('takes back a company that was switched off or gone, keeping its name', function () {
    $c = AtsCompany::create(['provider' => 'ashby', 'token' => 'acme', 'name' => 'Acme Labs', 'enabled' => false,
        'misses' => 3, 'gone_at' => now()]);
    Http::fake(['api.ashbyhq.com/*' => Http::response(['jobs' => []])]);

    $this->post('/sources/ashby/companies', ['input' => 'https://jobs.ashbyhq.com/acme'])->assertSessionHasNoErrors();

    expect($c->fresh()->only(['name', 'origin', 'enabled', 'misses', 'gone_at']))
        ->toBe(['name' => 'Acme Labs', 'origin' => 'user', 'enabled' => true, 'misses' => 0, 'gone_at' => null]);
});

it('rejects an address that is not a board', function () {
    $this->post('/sources/greenhouse/companies', ['input' => 'https://example.com/careers'])
        ->assertSessionHasErrors(['input' => "Paste the company's Greenhouse board address, "
            .'such as https://job-boards.greenhouse.io/acme.']);

    expect(AtsCompany::count())->toBe(0);
});

it('rejects a board that does not exist', function () {
    Http::fake(['api.ashbyhq.com/*' => Http::response(['success' => false], 404)]);

    $this->post('/sources/ashby/companies', ['input' => 'nosuchco'])
        ->assertSessionHasErrors(['input' => 'No Ashby job board at that address.']);
});

it('says so when the board host cannot be reached', function () {
    Http::fake(['api.ashbyhq.com/*' => Http::response('down', 503)]);

    $this->post('/sources/ashby/companies', ['input' => 'acme'])
        ->assertSessionHasErrors(['input' => 'Ashby could not be reached to check the board. Try again in a minute.']);
});

it('switches a company off', function () {
    $c = AtsCompany::create(['provider' => 'greenhouse', 'token' => 'acme', 'name' => 'Acme']);

    $this->patch("/sources/greenhouse/companies/{$c->id}", ['enabled' => false])->assertRedirect();

    expect($c->fresh()->enabled)->toBeFalse();
});

it('does not touch a company of another provider', function () {
    $c = AtsCompany::create(['provider' => 'ashby', 'token' => 'acme', 'name' => 'Acme']);

    $this->patch("/sources/greenhouse/companies/{$c->id}", ['enabled' => false])->assertNotFound();
    $this->get('/sources/remotive/companies')->assertNotFound();
});

it('searches companies by name, the owner\'s own first, then learned ones', function () {
    AtsCompany::create(['provider' => 'greenhouse', 'token' => 'acme', 'name' => 'Acme']);
    AtsCompany::create(['provider' => 'greenhouse', 'token' => 'zeta', 'name' => 'Zeta Acme', 'origin' => 'user']);
    AtsCompany::create(['provider' => 'greenhouse', 'token' => 'yak', 'name' => 'Yak Acme', 'origin' => 'learned']);
    AtsCompany::create(['provider' => 'greenhouse', 'token' => 'other', 'name' => 'Other']);
    AtsCompany::create(['provider' => 'ashby', 'token' => 'acme2', 'name' => 'Acme Two']);

    $this->get('/sources/greenhouse/companies?q=acme')->assertInertia(fn (Assert $page) => $page
        ->component('Sources/Companies')
        ->where('board.key', 'greenhouse')
        ->where('q', 'acme')
        ->where('companies.data.0.name', 'Zeta Acme')
        ->where('companies.data.0.board_url', 'https://job-boards.greenhouse.io/zeta')
        ->where('companies.data.1.name', 'Yak Acme')
        ->where('companies.data.1.origin', 'learned')
        ->where('companies.data.2.name', 'Acme')
        ->has('companies.data', 3)
        ->where('counts', ['total' => 4, 'enabled' => 4, 'user' => 1, 'learned' => 1]));
});

it('shows company counts on the Sources page', function () {
    AtsCompany::create(['provider' => 'ashby', 'token' => 'acme', 'name' => 'Acme']);
    AtsCompany::create(['provider' => 'ashby', 'token' => 'off', 'name' => 'Off', 'enabled' => false]);

    $this->get('/sources')->assertInertia(fn (Assert $page) => $page
        ->where('boards', function ($boards) {
            $b = collect($boards)->keyBy('key');

            return $b['ashby']['companies'] === ['total' => 2, 'enabled' => 1, 'user' => 0, 'learned' => 0]
                && $b['greenhouse']['companies'] === ['total' => 0, 'enabled' => 0, 'user' => 0, 'learned' => 0]
                && $b['remotive']['companies'] === null;
        }));
});
