<?php

use App\Enums\Stage;
use App\Models\AppSetting;
use App\Models\JobPosting;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

it('stores the Gmail tokens and client secret encrypted', function () {
    MailAccount::create(['email' => 'marko@example.test', 'refresh_token' => 'rt-secret', 'access_token' => 'at-secret']);
    AppSetting::current()->update(['google_client_secret' => 'gcs-secret']);

    expect(DB::table('mail_accounts')->value('refresh_token'))->not->toContain('rt-secret')
        ->and(DB::table('mail_accounts')->value('access_token'))->not->toContain('at-secret')
        ->and(MailAccount::current()?->refresh_token)->toBe('rt-secret')
        ->and(DB::table('app_settings')->value('google_client_secret'))->not->toContain('gcs-secret')
        ->and(AppSetting::current()->google_client_secret)->toBe('gcs-secret');
});

it('keeps one row per Gmail message', function () {
    MailMessage::factory()->create(['gmail_message_id' => 'm1']);
    MailMessage::factory()->create(['gmail_message_id' => 'm1']);
})->throws(UniqueConstraintViolationException::class);

it('has a pending suggestion only until handled', function () {
    $message = MailMessage::factory()->create(['suggested_stage' => Stage::InProcess]);
    expect($message->hasPendingSuggestion())->toBeTrue();

    $message->update(['suggestion_handled_at' => now()]);
    expect($message->fresh()?->hasPendingSuggestion())->toBeFalse();
});

it('has no pending suggestion when nothing was suggested', function () {
    expect(MailMessage::factory()->create()->hasPendingSuggestion())->toBeFalse();
});

it('links to the message in Gmail', function () {
    $message = MailMessage::factory()->make(['gmail_message_id' => '18c2f']);

    expect($message->gmailUrl('marko@example.test'))
        ->toBe('https://mail.google.com/mail/?authuser=marko%40example.test#all/18c2f');
});

it('does not let the owner add email events by hand', function () {
    $this->actingAs(User::factory()->create());
    $job = JobPosting::create(['title' => 'Senior PHP Engineer', 'description' => 'PHP']);

    $this->post("/jobs/{$job->id}/events", ['type' => 'email', 'body' => 'x'])->assertSessionHasErrors('type');
    expect($job->events()->count())->toBe(0);
});
