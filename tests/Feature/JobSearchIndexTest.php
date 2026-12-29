<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\JobPosting;
use Illuminate\Support\Facades\DB;

/** The ids of jobs whose indexed text contains the phrase. */
function indexed(string $phrase): array
{
    return DB::table('job_search')
        ->whereRaw('job_search MATCH ?', ['"'.$phrase.'"'])
        ->orderBy('rowid')
        ->pluck('rowid')
        ->all();
}

it('indexes a new job with its company name', function () {
    $company = Company::findOrCreateByName('Acme');
    $job = JobPosting::create([
        'title' => 'Backend developer', 'company_id' => $company->id,
        'location_text' => 'Belgrade', 'description' => 'We deploy to Kubernetes.',
    ]);

    expect(indexed('kubernetes'))->toBe([$job->id])
        ->and(indexed('acme'))->toBe([$job->id])
        ->and(indexed('belgrade'))->toBe([$job->id])
        ->and(indexed('backend'))->toBe([$job->id])
        ->and(indexed('kube'))->toBe([$job->id]);
});

it('ignores case and accents', function () {
    $job = JobPosting::create(['description' => 'Office in Zürich']);

    expect(indexed('ZURICH'))->toBe([$job->id]);
});

it('follows edits to the job and to its company', function () {
    $company = Company::findOrCreateByName('Acme');
    $job = JobPosting::create(['description' => 'Uses Kubernetes', 'company_id' => $company->id]);

    $job->update(['description' => 'Uses Nomad']);
    $company->update(['name' => 'Globex']);

    expect(indexed('kubernetes'))->toBe([])
        ->and(indexed('nomad'))->toBe([$job->id])
        ->and(indexed('acme'))->toBe([])
        ->and(indexed('globex'))->toBe([$job->id]);

    $job->update(['company_id' => Company::findOrCreateByName('Initech')->id]);

    expect(indexed('globex'))->toBe([])->and(indexed('initech'))->toBe([$job->id]);
});

it('drops a deleted job', function () {
    $job = JobPosting::create(['description' => 'Uses Kubernetes']);
    $job->delete();

    expect(indexed('kubernetes'))->toBe([]);
});

it('indexes the jobs saved before the migration', function () {
    $job = JobPosting::create(['description' => 'Uses Kubernetes']);
    $migration = require database_path('migrations/2026_12_28_200000_create_job_search_table.php');
    $migration->down();
    $migration->up();

    expect(indexed('kubernetes'))->toBe([$job->id]);
});
