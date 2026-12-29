<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\JobPosting;
use App\Models\User;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

/** The ids the endpoint returns for the query. */
function found(string $q): array
{
    return collect(test()->getJson('/board/search?q='.urlencode($q))->assertOk()->json('matches'))
        ->pluck('id')->sort()->values()->all();
}

it('finds jobs by a word in the description', function () {
    $kube = JobPosting::create(['title' => 'Backend developer', 'description' => 'We deploy to Kubernetes on AWS.']);
    JobPosting::create(['title' => 'Frontend developer', 'description' => 'Vue and Tailwind.']);

    expect(found('kubernetes'))->toBe([$kube->id])
        ->and(found('KUBER'))->toBe([$kube->id]);
});

it('needs every term, each in any field', function () {
    $acme = Company::findOrCreateByName('Acme');
    $both = JobPosting::create(['company_id' => $acme->id, 'description' => 'Uses Kubernetes.']);
    JobPosting::create(['description' => 'Uses Kubernetes.']);
    JobPosting::create(['company_id' => $acme->id, 'description' => 'Uses Nomad.']);

    expect(found('acme kubernetes'))->toBe([$both->id]);
});

it('takes quoted words as one phrase', function () {
    $phrase = JobPosting::create(['description' => 'You love event sourcing.']);
    JobPosting::create(['description' => 'An event for sourcing teams.']);

    expect(found('"event sourcing"'))->toBe([$phrase->id])
        ->and(found('event sourcing'))->toHaveCount(2);
});

it('leaves out terms shorter than three characters and skipped jobs', function () {
    $job = JobPosting::create(['description' => 'Go and Kubernetes.']);
    JobPosting::create(['description' => 'Kubernetes too.', 'skip_reason' => 'keyword']);

    expect(found('go kubernetes'))->toBe([$job->id])
        ->and(found('go'))->toBe([]);
});

it('does not break on quotes and search syntax in the query', function () {
    $job = JobPosting::create(['description' => 'C++ and "modern" NEAR tools (OR not).']);

    expect(found('c++'))->toBe([$job->id])
        ->and(found('NEAR OR'))->toBe([$job->id])
        ->and(found('mod"ern'))->toBe([]);
});

it('takes a query sent as a list as an empty one', function () {
    JobPosting::create(['description' => 'Laravel']);

    $this->getJson('/board/search?q[]=Laravel')->assertOk()->assertJson(['matches' => []]);
});

it('returns a one-line piece of the description around the match', function () {
    $words = str_repeat('Lorem ipsum dolor sit amet. ', 20);
    JobPosting::create(['description' => "## About\n\n{$words}We **deploy** to Kubernetes\nevery day. {$words}"]);

    $snippet = $this->getJson('/board/search?q=kubernetes')->json('matches.0.snippet');

    expect($snippet)->toContain('deploy to Kubernetes every day')
        ->not->toContain('*')->not->toContain("\n")
        ->and(mb_strlen($snippet))->toBeLessThan(120);
});

it('is only for the signed-in owner', function () {
    auth()->logout();
    $this->getJson('/board/search?q=kubernetes')->assertUnauthorized();
});
