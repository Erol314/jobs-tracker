<?php

declare(strict_types=1);

use App\Discovery\Boards\Greenhouse;
use App\Discovery\Boards\Himalayas;
use App\Discovery\CompanyLeads;
use App\Discovery\Discovery;
use App\Discovery\FoundPosting;
use App\Models\AtsCompany;
use App\Models\Company;
use App\Models\CompanyLead;
use App\Models\Profile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/** @param  list<string>  $hints */
function leadPosting(
    string $company, string $title = 'Backend Engineer', string $description = '', array $hints = [],
): FoundPosting {
    return new FoundPosting(
        externalId: $company.$title, url: 'https://example.com/'.md5($company.$title), title: $title,
        company: $company, location: 'Remote', description: $description, postedAt: null, companyHints: $hints,
    );
}

it('gives one key to the spellings of a company name, and none to names too short to guess from', function () {
    expect(CompanyLeads::key('TRM Labs Inc.'))->toBe('trmlabs')
        ->and(CompanyLeads::key('trm labs'))->toBe('trmlabs')
        ->and(CompanyLeads::key('TRM-Labs'))->toBe('trmlabs')
        ->and(CompanyLeads::key('Acme Sp. z o.o.'))->toBe('acme')
        ->and(CompanyLeads::key('Nordic Oy'))->toBe('nordic')
        ->and(CompanyLeads::key('AI'))->toBeNull()
        ->and(CompanyLeads::key('🚀'))->toBeNull()
        ->and(CompanyLeads::key(null))->toBeNull();
});

it('remembers a company once, whatever the spelling', function () {
    $created = CompanyLeads::collect(new Himalayas, [
        leadPosting('TRM Labs', hints: ['trm-labs']), leadPosting('TRM Labs Inc.'), leadPosting('trm labs'),
    ]);

    expect($created)->toBe(1)
        ->and(CompanyLead::sole())->name->toBe('TRM Labs')->title->toBe('Backend Engineer')
        ->hints->toBe(['trm-labs'])->links->toBe([])->status->toBe(CompanyLead::PENDING);
    expect(CompanyLeads::collect(new Himalayas, [leadPosting('TRM LABS')]))->toBe(0);
});

it('skips companies a board list already has, by name or token, and blocked companies', function () {
    AtsCompany::create(['provider' => 'greenhouse', 'token' => 'canonical', 'name' => 'Canonical Ltd']);
    AtsCompany::create(['provider' => 'ashby', 'token' => 'wunder-graph', 'name' => 'Something else']);
    Company::findOrCreateByName('Blocked Co')->update(['blocked_at' => now()]);

    $created = CompanyLeads::collect(new Himalayas, [
        leadPosting('Canonical'), leadPosting('Wunder Graph'), leadPosting('Blocked Co'), leadPosting(''),
    ]);

    expect($created)->toBe(0)->and(CompanyLead::count())->toBe(0);
});

it('keeps the links to job boards a posting gives', function () {
    $text = 'Apply: [here](https://jobs.ashbyhq.com/mastra/abc-123) '
        .'or https://job-boards.greenhouse.io/mastra/jobs/42. More at https://mastra.ai/careers.';
    CompanyLeads::collect(new Himalayas, [leadPosting('Mastra', description: $text)]);

    expect(CompanyLead::sole()->links)->toBe([
        ['provider' => 'ashby', 'token' => 'mastra'], ['provider' => 'greenhouse', 'token' => 'mastra'],
    ]);
});

it('learns nothing from the company boards themselves', function () {
    expect(CompanyLeads::collect(new Greenhouse, [leadPosting('Acme')]))->toBe(0);
});

it('remembers companies from jobs open to the owner, matching the keywords or not', function () {
    Queue::fake();
    Profile::current()->update([
        'residence_country' => 'RS', 'must_have_keywords' => ['php'], 'must_not_keywords' => [],
    ]);
    $job = fn (string $id, string $company, array $countries) => [
        'guid' => "https://himalayas.app/companies/c/jobs/{$id}", 'title' => 'Go Engineer', 'companyName' => $company,
        'locationRestrictions' => $countries, 'description' => '<p>Go</p>', 'pubDate' => 1797858300,
    ];
    Http::fake(['himalayas.app/*' => Http::response(['jobs' => [
        $job('1', 'Open Co', []), $job('2', 'US Only Co', ['United States']),
    ]])]);

    app(Discovery::class)->run(new Himalayas);

    expect(CompanyLead::pluck('name')->all())->toBe(['Open Co']);
});
