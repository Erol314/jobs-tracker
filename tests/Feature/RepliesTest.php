<?php

use App\Enums\AssessmentMode;
use App\Enums\ClosedReason;
use App\Enums\EventType;
use App\Enums\MailStatus;
use App\Enums\ReplyCategory;
use App\Enums\Stage;
use App\Jobs\ClassifyReply;
use App\Jobs\RunClaudeCodeReplies;
use App\Mail\ReplyClassification;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\JobPosting;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\User;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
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
        'suggested_stage' => Stage::Interviewing, 'received_at' => now()->subDay(),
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
        ->has('waiting', 1)
        ->where('waiting.0.waiting', true)
        ->where('waiting.0.running', false));
});

it('says when the mailbox was last checked, and why the last check failed', function () {
    MailAccount::sole()->update([
        'last_synced_at' => '2026-12-23 11:00',
        'last_error' => 'Access to the mailbox was refused.',
    ]);

    $this->get('/replies')->assertInertia(fn (Assert $page) => $page
        ->where('account.last_synced_at', fn (string $at) => str_starts_with($at, '2026-12-23T11:00'))
        ->where('account.last_error', 'Access to the mailbox was refused.'));
});

it('counts the replies waiting for the owner on every page, for the sidebar', function () {
    $job = repliedJob();
    rejection($job); // a stage change to review
    rejection($job)->update(['suggestion_handled_at' => now()]); // already handled
    MailMessage::factory()->create(['status' => MailStatus::Waiting]); // for Claude Code to sort
    MailMessage::factory()->create(['status' => MailStatus::Queued]); // the queue sorts it alone
    MailMessage::factory()->create(['status' => MailStatus::Unrelated]);

    $this->get('/board')->assertInertia(fn (Assert $page) => $page->where('repliesNeedingYou', 2));
});

it('gives each reply its kind, and its job\'s stage and board, for the colours and logos', function () {
    $job = repliedJob();
    $job->update(['source' => 'remotive']);
    rejection($job);

    $this->get('/replies')->assertInertia(fn (Assert $page) => $page
        ->where('pending.0.category_key', 'rejection')
        ->where('pending.0.job.stage', 'applied')
        ->where('pending.0.job.source', 'remotive')
        ->where('pending.0.job.source_name', 'Remotive'));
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

/** A stand-in for the claude program, so the runner has a path to run (the process itself is faked). */
function fakeClaudeForReplies(): void
{
    $path = tempnam(sys_get_temp_dir(), 'claude');
    chmod($path, 0755);
    $settings = AppSetting::current();
    $settings->setAgentCliPath('claude_code', $path);
    $settings->assessment_mode = AssessmentMode::AgentCli;
    $settings->save();
}

it('shows a reply found for a job before Claude has read it', function () {
    $job = repliedJob();
    $found = MailMessage::factory()->create(['status' => MailStatus::Waiting, 'job_posting_id' => $job->id, 'subject' => 'Next steps']);
    MailMessage::factory()->create(['status' => MailStatus::Waiting]); // not linked to this job

    $this->get(route('jobs.show', $job))->assertInertia(fn (Assert $page) => $page
        ->has('waitingReplies', 1)
        ->where('waitingReplies.0.id', $found->id)
        ->where('waitingReplies.0.subject', 'Next steps'));
});

it('marks board cards with a reply found or to review', function () {
    $waiting = repliedJob();
    MailMessage::factory()->create(['status' => MailStatus::Waiting, 'job_posting_id' => $waiting->id]);
    $review = repliedJob();
    rejection($review);
    $quiet = repliedJob();

    $this->get('/board')->assertInertia(fn (Assert $page) => $page->where('lanes.applied', function ($cards) use ($waiting, $review, $quiet) {
        $replies = collect($cards)->pluck('reply', 'id');

        return $replies[$waiting->id] === 'waiting' && $replies[$review->id] === 'review' && $replies[$quiet->id] === null;
    }));
});

it('sorts now with agent CLI in agent CLI mode', function () {
    Queue::fake();
    AppSetting::current()->update(['assessment_mode' => AssessmentMode::AgentCli]);
    $message = MailMessage::factory()->create(['status' => MailStatus::Waiting, 'error' => 'Claude Code stopped: Not logged in']);

    $this->post(route('replies.sort'))->assertRedirect()->assertInertiaFlash('toast.message', 'AI is reading 1 reply…');

    Queue::assertPushed(RunClaudeCodeReplies::class);
    expect($message->fresh()->run_requested_at)->not->toBeNull()->and($message->fresh()->error)->toBeNull();
});

it('sorts now through the API in API mode', function () {
    Queue::fake();
    $settings = AppSetting::current();
    $settings->activeProvider->update(['api_key' => 'sk-test']);
    $settings->update(['assessment_mode' => AssessmentMode::Api]);
    $message = MailMessage::factory()->create(['status' => MailStatus::Waiting]);

    $this->post(route('replies.sort'))->assertInertiaFlash('toast.message', 'Sorting 1 reply…');

    Queue::assertPushed(ClassifyReply::class);
    expect($message->fresh()->status)->toBe(MailStatus::Queued);
});

it('runs Claude Code with the replies prompt and says why a reply stayed unsorted', function () {
    fakeClaudeForReplies();
    Process::fake(['*' => Process::result(json_encode(['is_error' => false, 'result' => 'done']))]);
    $message = MailMessage::factory()->create(['status' => MailStatus::Waiting, 'run_requested_at' => now()]);

    app()->call([new RunClaudeCodeReplies, 'handle']);

    Process::assertRan(fn (PendingProcess $p) => str_contains(implode(' ', (array) $p->command), 'list-waiting-replies'));
    $message->refresh();
    expect($message->run_requested_at)->toBeNull()
        ->and($message->status)->toBe(MailStatus::Waiting)
        ->and($message->error)->toBe('Claude Code finished without sorting this reply.');
});

it('keeps the reason Claude Code gave when it could not run', function () {
    fakeClaudeForReplies();
    Process::fake(['*' => Process::result(json_encode(['is_error' => true, 'result' => 'Not logged in · Please run /login']))]);
    $message = MailMessage::factory()->create(['status' => MailStatus::Waiting, 'run_requested_at' => now()]);

    app()->call([new RunClaudeCodeReplies, 'handle']);

    expect($message->fresh()->error)->toBe('Claude Code stopped: Not logged in · Please run /login');
});

it('does not start Claude Code when nothing asked for it', function () {
    fakeClaudeForReplies();
    MailMessage::factory()->create(['status' => MailStatus::Waiting]);

    app()->call([new RunClaudeCodeReplies, 'handle']);

    Process::assertNothingRan();
});

it('unlinks a reply Claude finds is about no application', function () {
    $job = repliedJob();
    $message = MailMessage::factory()->create(['status' => MailStatus::Waiting, 'job_posting_id' => $job->id, 'run_requested_at' => now()]);

    ReplyClassification::save($message, ['job_id' => null, 'category' => 'other', 'summary' => 'A newsletter.'], ReplyClassification::activeJobs());

    $message->refresh();
    expect($message->status)->toBe(MailStatus::Unrelated)->and($message->job_posting_id)->toBeNull()->and($message->run_requested_at)->toBeNull();
});
