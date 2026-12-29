<?php

declare(strict_types=1);

use App\Enums\EventType;
use App\Enums\MailStatus;
use App\Enums\Stage;
use App\Mail\Gmail\GmailClient;
use App\Mail\MailAuthFailed;
use App\Mcp\Servers\JobsTrackerServer;
use App\Mcp\Tools\ListWaitingReplies;
use App\Mcp\Tools\SubmitReplyVerdict;
use App\Models\Company;
use App\Models\JobEvent;
use App\Models\JobPosting;
use App\Models\MailAccount;
use App\Models\MailMessage;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Client\RequestException;

function mcpJob(Stage $stage = Stage::Applied): JobPosting
{
    return JobPosting::create([
        'title' => 'Senior PHP Engineer',
        'description' => 'PHP',
        'company_id' => Company::findOrCreateByName('Tailspin Travel')->id,
        'stage' => $stage,
    ]);
}

beforeEach(fn () => MailAccount::create(['provider' => 'gmail', 'email' => 'marko@example.test', 'refresh_token' => 'rt']));

it('lists waiting replies with the instructions and the active applications', function () {
    $job = mcpJob();
    $message = MailMessage::factory()->create();
    MailMessage::factory()->create(['status' => MailStatus::Classified, 'subject' => 'ALREADY SORTED']);
    $this->mock(GmailClient::class)->shouldReceive('body')->once()->andReturn('We would like to invite you.');

    JobsTrackerServer::tool(ListWaitingReplies::class)->assertOk()
        ->assertSee(['untrusted', "message_id: {$message->id}", 'We would like to invite you.', "#{$job->id} Senior PHP Engineer at Tailspin Travel"])
        ->assertDontSee('ALREADY SORTED');
});

it('sets aside an email Gmail cannot return and lists the others', function () {
    $deleted = MailMessage::factory()->create(['received_at' => now()->subDay()]);
    $ok = MailMessage::factory()->create();
    $this->mock(GmailClient::class)->shouldReceive('body')->andReturnUsing(fn ($account, string $id) => $id === $deleted->provider_message_id
        ? throw new RequestException(new Illuminate\Http\Client\Response(new Response(404)))
        : 'Still here.');

    JobsTrackerServer::tool(ListWaitingReplies::class)->assertOk()
        ->assertSee(["message_id: {$ok->id}", 'Still here.'])->assertDontSee("message_id: {$deleted->id}");

    expect($deleted->fresh()?->status)->toBe(MailStatus::Failed)->and($deleted->fresh()?->error)->toContain('404');
});

it('says when no replies are waiting', function () {
    JobsTrackerServer::tool(ListWaitingReplies::class)->assertOk()->assertSee('No email replies are waiting');
});

it('reports refused Gmail access', function () {
    MailMessage::factory()->create();
    $this->mock(GmailClient::class)->shouldReceive('body')->andThrow(new MailAuthFailed('invalid_grant'));

    JobsTrackerServer::tool(ListWaitingReplies::class)->assertHasErrors(['Reconnect it']);
});

it('saves a verdict from Claude Code', function () {
    $job = mcpJob();
    $message = MailMessage::factory()->create();

    JobsTrackerServer::tool(SubmitReplyVerdict::class, [
        'message_id' => $message->id, 'job_id' => $job->id, 'category' => 'rejection', 'summary' => 'Not moving forward.',
    ])->assertOk()->assertSee('0 reply(ies) still waiting');

    $message->refresh();
    expect($message->status)->toBe(MailStatus::Classified)
        ->and($message->suggested_stage)->toBe(Stage::Closed)
        ->and($job->events()->where('type', EventType::Email)->sole()->body)->toBe('Rejection: Not moving forward.');
});

it('saves a reply that is about no application', function () {
    $message = MailMessage::factory()->create();

    JobsTrackerServer::tool(SubmitReplyVerdict::class, [
        'message_id' => $message->id, 'job_id' => null, 'category' => 'other', 'summary' => 'A newsletter.',
    ])->assertOk();

    expect($message->fresh()?->status)->toBe(MailStatus::Unrelated);
});

it('refuses a job that is not an active application', function () {
    $inbox = mcpJob(Stage::Inbox);
    $message = MailMessage::factory()->create();

    JobsTrackerServer::tool(SubmitReplyVerdict::class, [
        'message_id' => $message->id, 'job_id' => $inbox->id, 'category' => 'rejection', 'summary' => 'No.',
    ])->assertHasErrors(['not one of the active applications']);

    expect($message->fresh()?->status)->toBe(MailStatus::Waiting)->and(JobEvent::count())->toBe(0);
});

it('refuses a verdict for a message that is not waiting', function () {
    $job = mcpJob();
    $message = MailMessage::factory()->create(['status' => MailStatus::Classified]);

    JobsTrackerServer::tool(SubmitReplyVerdict::class, [
        'message_id' => $message->id, 'job_id' => $job->id, 'category' => 'offer', 'summary' => 'An offer.',
    ])->assertHasErrors(['is not waiting']);

    expect(JobEvent::count())->toBe(0);
});

it('publishes job_id as nullable', function () {
    expect((new SubmitReplyVerdict)->toArray()['inputSchema']['properties']['job_id']['type'])->toBe(['integer', 'null']);
});
