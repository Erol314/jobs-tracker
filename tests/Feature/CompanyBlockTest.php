<?php

declare(strict_types=1);

use App\Enums\AssessmentStatus;
use App\Enums\SkipReason;
use App\Enums\Stage;
use App\Models\AtsCompany;
use App\Models\Company;
use App\Models\JobPosting;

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
