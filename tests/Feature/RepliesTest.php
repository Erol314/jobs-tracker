<?php

use App\Enums\ClosedReason;
use App\Enums\EventType;
use App\Enums\MailStatus;
use App\Enums\ReplyCategory;
use App\Enums\Stage;
use App\Models\Company;
use App\Models\JobPosting;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function repliedJob(): JobPosting
{
    return JobPosting::create([
        'title' => 'Senior PHP Engineer',
        'description' => 'PHP',
        'company_id' => Company::findOrCreateByName('Tailspin Travel')->id,
        'stage' => Stage::Applied,
    ]);
}

function rejection(JobPosting $job): MailMessage
{
    return MailMessage::factory()->create([
        'status' => MailStatus::Classified,
        'job_posting_id' => $job->id,
        'category' => ReplyCategory::Rejection,
        'summary' => 'Not moving forward.',
        'suggested_stage' => Stage::Closed,
        'suggested_closed_reason' => ClosedReason::Rejected,
    ]);
}

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    MailAccount::create(['provider' => 'gmail', 'email' => 'marko@example.test', 'refresh_token' => 'rt']);
});

it('moves the job when the owner accepts the suggestion', function () {
    $job = repliedJob();
    $message = rejection($job);

    $this->from('/replies')->post(route('replies.accept', $message))->assertRedirect('/replies');

    $job->refresh();
    expect($job->stage)->toBe(Stage::Closed)
        ->and($job->closed_reason)->toBe(ClosedReason::Rejected)
        ->and($message->fresh()?->suggestion_handled_at)->not->toBeNull()
        ->and($job->events()->where('type', EventType::StageChanged)->sole()->body)->toBe('applied → closed');
});

it('dismisses a suggestion without moving the job', function () {
    $job = repliedJob();
    $message = rejection($job);

    $this->post(route('replies.dismiss', $message))->assertRedirect();

    expect($job->fresh()?->stage)->toBe(Stage::Applied)
        ->and($message->fresh()?->suggestion_handled_at)->not->toBeNull()
        ->and($job->events()->count())->toBe(0);
});

it('refuses to accept twice', function () {
    $job = repliedJob();
    $message = rejection($job);

    $this->post(route('replies.accept', $message));
    $this->post(route('replies.accept', $message))->assertStatus(422);

    expect($job->events()->where('type', EventType::StageChanged)->count())->toBe(1);
});

it('does not move a job back when an older suggestion no longer applies', function () {
    $job = repliedJob();
    $invite = MailMessage::factory()->create([
        'status' => MailStatus::Classified, 'job_posting_id' => $job->id, 'category' => ReplyCategory::Interview,
        'suggested_stage' => Stage::InProcess, 'received_at' => now()->subDay(),
    ]);
    $this->post(route('replies.accept', rejection($job)));

    $this->post(route('replies.accept', $invite))->assertRedirect()->assertInertiaFlash('toast.type', 'error');

    expect($job->fresh()?->stage)->toBe(Stage::Closed)
        ->and($job->fresh()?->closed_reason)->toBe(ClosedReason::Rejected)
        ->and($invite->fresh()?->suggestion_handled_at)->not->toBeNull()
        ->and($job->events()->where('type', EventType::StageChanged)->count())->toBe(1);
});

it('refuses to accept a reply that suggested nothing', function () {
    $message = MailMessage::factory()->create(['status' => MailStatus::Classified, 'job_posting_id' => repliedJob()->id]);

    $this->post(route('replies.accept', $message))->assertStatus(422);
});

it('lists pending, recent and unmatched replies', function () {
    $job = repliedJob();
    $pending = rejection($job);
    MailMessage::factory()->create(['status' => MailStatus::Classified, 'job_posting_id' => $job->id, 'category' => ReplyCategory::Acknowledgement]);
    MailMessage::factory()->create(['status' => MailStatus::Unrelated, 'received_at' => now()->subDays(2)]);
    MailMessage::factory()->create(['status' => MailStatus::Failed, 'error' => 'Claude returned no answer']);
    MailMessage::factory()->create(['status' => MailStatus::Unrelated, 'received_at' => now()->subDays(40)]);
    MailMessage::factory()->create(['status' => MailStatus::Waiting]);

    $this->get('/replies')->assertInertia(fn (Assert $page) => $page
        ->component('Replies/Index')
        ->where('account.email', 'marko@example.test')
        ->has('pending', 1)
        ->where('pending.0.id', $pending->id)
        ->where('pending.0.category', 'Rejection')
        ->where('pending.0.suggested_stage', 'closed')
        ->where('pending.0.suggested_closed_reason', 'rejected')
        ->where('pending.0.job.company', 'Tailspin Travel')
        ->where('pending.0.web_url', 'https://mail.google.com/mail/?authuser=marko%40example.test#all/'.$pending->provider_message_id)
        ->where('pending.0.provider_label', 'Gmail')
        ->has('recent', 1) // the pending one is listed once, under pending
        ->has('unmatched', 2)
        ->where('waiting', 1));
});

it('shows an empty page when Gmail is not connected', function () {
    MailAccount::query()->delete();

    $this->get('/replies')->assertInertia(fn (Assert $page) => $page
        ->where('account', null)->has('pending', 0)->has('recent', 0)->has('unmatched', 0));
});

it('shows the pending suggestion on the job page', function () {
    $job = repliedJob();
    $message = rejection($job);
    rejection(repliedJob()); // another job's suggestion
    MailMessage::factory()->create(['job_posting_id' => $job->id, 'suggested_stage' => Stage::Closed, 'suggestion_handled_at' => now(), 'status' => MailStatus::Classified]);

    $this->get(route('jobs.show', $job))->assertInertia(fn (Assert $page) => $page
        ->has('pendingReplies', 1)
        ->where('pendingReplies.0.id', $message->id));
});
