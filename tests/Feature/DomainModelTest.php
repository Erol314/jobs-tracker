<?php

use App\Enums\ClosedReason;
use App\Enums\EventType;
use App\Enums\Stage;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\JobPosting;
use App\Models\MailAccount;
use Illuminate\Support\Facades\DB;

it('finds or creates a company by normalized name', function () {
    $a = Company::findOrCreateByName('Xebia');
    $b = Company::findOrCreateByName('XEBIA ');

    expect($a->id)->toBe($b->id)
        ->and(Company::count())->toBe(1)
        ->and($a->name)->toBe('Xebia');
});

it('stores keys and tokens encrypted', function (string $model, string $secret) {
    $row = $model === MailAccount::class
        ? MailAccount::create(['provider' => 'gmail', 'email' => 'marko@example.test', 'refresh_token' => 'rt'])
        : AppSetting::current();
    $row->update([$secret => 'in-the-clear']);

    expect(DB::table($row->getTable())->value($secret))->toBeString()->not->toContain('in-the-clear')
        ->and($row->fresh()->{$secret})->toBe('in-the-clear');
})->with([
    [AppSetting::class, 'claude_api_key'], [AppSetting::class, 'google_client_secret'],
    [MailAccount::class, 'refresh_token'], [MailAccount::class, 'access_token'],
]);

it('moves a job between stages and records the event', function () {
    $job = JobPosting::create(['description' => 'Senior PHP']);
    expect($job->fresh()->stage)->toBe(Stage::Inbox);

    $job->moveTo(Stage::Closed, ClosedReason::Ghosted);
    $job->refresh();

    expect($job->stage)->toBe(Stage::Closed)
        ->and($job->closed_reason)->toBe(ClosedReason::Ghosted)
        ->and($job->stage_changed_at)->not->toBeNull()
        ->and($job->events()->count())->toBe(1)
        ->and($job->events()->first()->type)->toBe(EventType::StageChanged)
        ->and($job->events()->first()->body)->toBe('inbox → closed');

    $job->moveTo(Stage::Applied);
    expect($job->fresh()->closed_reason)->toBeNull();
});
