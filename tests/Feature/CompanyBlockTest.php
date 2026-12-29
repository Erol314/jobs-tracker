<?php

declare(strict_types=1);

use App\Enums\AssessmentStatus;
use App\Enums\SkipReason;
use App\Enums\Stage;
use App\Models\AtsCompany;
use App\Models\Company;
use App\Models\JobPosting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('skips the company\'s Inbox jobs, drops their unstarted checks, and stops reading its boards', function () {
    $company = Company::findOrCreateByName('Acme Labs');
    $inbox = JobPosting::create(['company_id' => $company->id, 'title' => 'Dev', 'description' => 'x']);
    $queued = $inbox->assessments()->create(['model' => 'm', 'status' => AssessmentStatus::Queued]);
    $checked = JobPosting::create(['company_id' => $company->id, 'title' => 'Dev 2', 'description' => 'x']);
    $done = $checked->assessments()->create(['model' => 'm', 'status' => AssessmentStatus::Done]);
    $applied = JobPosting::create(['company_id' => $company->id, 'title' => 'Dev 3', 'description' => 'x',
        'stage' => Stage::Applied]);
    $other = JobPosting::create(['title' => 'Elsewhere', 'description' => 'x']);
    $board = AtsCompany::create(['provider' => 'ashby', 'token' => 'acme', 'name' => 'Acme Labs']);
    $otherBoard = AtsCompany::create(['provider' => 'ashby', 'token' => 'beta', 'name' => 'Beta']);

    expect($company->block('Agency, not a real employer'))->toBe(['skipped' => 2, 'boards' => 1]);

    expect($company->fresh()->blocked_at)->not->toBeNull()
        ->and($company->fresh()->block_note)->toBe('Agency, not a real employer')
        ->and($inbox->fresh()->skip_reason)->toBe(SkipReason::BlockedCompany)
        ->and($queued->fresh())->toBeNull()
        ->and($done->fresh())->not->toBeNull()
        ->and($applied->fresh()->skip_reason)->toBeNull()
        ->and($other->fresh()->skip_reason)->toBeNull()
        ->and($board->fresh()->enabled)->toBeFalse()
        ->and($otherBoard->fresh()->enabled)->toBeTrue();

    $company->unblock();

    expect($company->fresh()->blocked_at)->toBeNull()
        ->and($inbox->fresh()->skip_reason)->toBe(SkipReason::BlockedCompany);
});

it('blocks and unblocks from the app, and lists blocked companies on the job profile', function () {
    $this->actingAs(User::factory()->create());
    $company = Company::findOrCreateByName('Acme Labs');
    $job = JobPosting::create(['company_id' => $company->id, 'title' => 'Dev', 'description' => 'x']);

    $this->get("/jobs/{$job->id}")->assertInertia(fn (Assert $page) => $page
        ->where('job.company_id', $company->id)->where('job.company_blocked', false));

    $this->from("/jobs/{$job->id}")->post("/companies/{$company->id}/block", ['note' => 'Agency'])
        ->assertRedirect("/jobs/{$job->id}");

    expect($company->fresh()->block_note)->toBe('Agency')
        ->and($job->fresh()->skip_reason)->toBe(SkipReason::BlockedCompany);
    $this->get("/jobs/{$job->id}")->assertInertia(fn (Assert $page) => $page->where('job.company_blocked', true));
    $this->get('/job-profile')->assertInertia(fn (Assert $page) => $page
        ->has('blockedCompanies', 1)->where('blockedCompanies.0.name', 'Acme Labs')
        ->where('blockedCompanies.0.block_note', 'Agency'));

    $this->from('/job-profile')->delete("/companies/{$company->id}/block")->assertRedirect('/job-profile');

    expect($company->fresh()->blocked_at)->toBeNull();
    $this->get('/job-profile')->assertInertia(fn (Assert $page) => $page->has('blockedCompanies', 0));
});

it('needs a signed-in owner to block a company', function () {
    $company = Company::findOrCreateByName('Acme Labs');

    $this->post("/companies/{$company->id}/block")->assertRedirect('/login');

    expect($company->fresh()->blocked_at)->toBeNull();
});
