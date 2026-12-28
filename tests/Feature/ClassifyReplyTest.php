<?php

use App\Ai\LlmGateway;
use App\Enums\AssessmentMode;
use App\Enums\EventType;
use App\Enums\MailStatus;
use App\Enums\Stage;
use App\Jobs\ClassifyReply;
use App\Jobs\SyncMailbox;
use App\Mail\FoundMessage;
use App\Mail\Gmail\GmailClient;
use App\Mail\MailAuthFailed;
use App\Mail\MailSearch;
use App\Mail\ReplyClassification;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\JobEvent;
use App\Models\JobPosting;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\User;
use Carbon\CarbonImmutable;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

function replyJob(Stage $stage = Stage::Applied): JobPosting
{
    return JobPosting::create([
        'title' => 'Senior PHP Engineer',
        'description' => 'PHP',
        'company_id' => Company::findOrCreateByName('Tailspin Travel')->id,
        'stage' => $stage,
    ]);
}

function queuedReply(): MailMessage
{
    return MailMessage::factory()->create(['status' => MailStatus::Queued, 'received_at' => '2026-12-20 10:00']);
}

function claudeAnswers(?array $data, ?callable $inspect = null): void
{
    $status = $data === null ? 'empty' : 'ok';
    test()->mock(LlmGateway::class)->shouldReceive('structured')->once()
        ->andReturnUsing(function (...$args) use ($data, $status, $inspect) {
            $inspect && $inspect(...$args);

            return ['status' => $status, 'stop_reason' => 'end_turn', 'data' => $data];
        });
}

function gmailBody(string $body = 'Hi Marko, we would like to invite you to a call.'): void
{
    test()->mock(GmailClient::class)->shouldReceive('body')->andReturn($body);
}

function classify(MailMessage $message): ?MailMessage
{
    app()->call([new ClassifyReply($message->id), 'handle']);

    return $message->fresh();
}

beforeEach(function () {
    $settings = AppSetting::current();
    $settings->activeProvider->update(['api_key' => 'sk-test']);
    $settings->update(['assessment_mode' => AssessmentMode::Api]);
    MailAccount::create(['provider' => 'gmail', 'email' => 'marko@example.test', 'refresh_token' => 'rt']);
});

it('logs the reply on the job and suggests the next stage', function () {
    $job = replyJob();
    gmailBody();
    claudeAnswers(['job_id' => $job->id, 'category' => 'interview', 'summary' => 'Invites to a 30-minute call next week.']);

    $message = classify(queuedReply());

    expect($message->status)->toBe(MailStatus::Classified)
        ->and($message->job_posting_id)->toBe($job->id)
        ->and($message->summary)->toBe('Invites to a 30-minute call next week.')
        ->and($message->suggested_stage)->toBe(Stage::Interviewing)
        ->and($message->suggested_closed_reason)->toBeNull()
        ->and($message->hasPendingSuggestion())->toBeTrue();
    $event = $job->events()->sole();
    expect($event->type)->toBe(EventType::Email)
        ->and($event->body)->toBe('Interview invite: Invites to a 30-minute call next week.')
        ->and($event->occurred_at->toDateTimeString())->toBe('2026-12-20 10:00:00')
        ->and($job->fresh()?->stage)->toBe(Stage::Applied); // nothing moves without the owner
});

it('sends Claude the email and the active applications only', function () {
    $job = replyJob();
    $inbox = JobPosting::create(['title' => 'WordPress Developer', 'description' => 'WP', 'stage' => Stage::Inbox]);
    gmailBody('BODY-TEXT');
    claudeAnswers(
        ['job_id' => null, 'category' => 'other', 'summary' => 'x'],
        function ($model, $effort, $system, $user) use ($job, $inbox) {
            expect($effort)->toBe('low')->and($system)->toBe(ReplyClassification::INSTRUCTIONS)
                ->and($user)->toContain('BODY-TEXT')
                ->toContain("#{$job->id} Senior PHP Engineer at Tailspin Travel (applied)")
                ->toContain('From: Tailspin Travel Hiring <recruiting@tailspin.example>')
                ->not->toContain("#{$inbox->id} ");
        },
    );

    classify(queuedReply());
});

it('marks a reply about no listed job as unrelated', function () {
    replyJob();
    gmailBody();
    claudeAnswers(['job_id' => null, 'category' => 'other', 'summary' => 'A newsletter.']);

    $message = classify(queuedReply());

    expect($message->status)->toBe(MailStatus::Unrelated)->and($message->job_posting_id)->toBeNull()
        ->and(JobEvent::count())->toBe(0);
});

it('fails when Claude names a job that is not active', function () {
    replyJob();
    $inbox = replyJob(Stage::Inbox);
    gmailBody();
    claudeAnswers(['job_id' => $inbox->id, 'category' => 'rejection', 'summary' => 'No.']);

    $message = classify(queuedReply());

    expect($message->status)->toBe(MailStatus::Failed)
        ->and($message->error)->toBe("Job #{$inbox->id} is not one of the active applications.")
        ->and($message->job_posting_id)->toBeNull()
        ->and(JobEvent::count())->toBe(0);
});

it('fails when Claude returns no data', function () {
    gmailBody();
    claudeAnswers(null);

    expect(classify(queuedReply())->status)->toBe(MailStatus::Failed);
});

it('fails without an AI provider key, before reading Gmail', function () {
    AppSetting::current()->activeProvider->update(['api_key' => null]);
    $this->mock(GmailClient::class)->shouldNotReceive('body');

    $message = classify(queuedReply());

    expect($message->status)->toBe(MailStatus::Failed)->and($message->error)->toBe('No AI provider is configured.');
});

it('fails when Google refuses access', function () {
    $this->mock(GmailClient::class)->shouldReceive('body')->andThrow(new MailAuthFailed('invalid_grant'));
    $this->mock(LlmGateway::class)->shouldNotReceive('structured');

    expect(classify(queuedReply())->status)->toBe(MailStatus::Failed);
});

it('fails when Gmail cannot return the email', function () {
    $this->mock(GmailClient::class)->shouldReceive('body')
        ->andThrow(new RequestException(new Illuminate\Http\Client\Response(new Response(404))));

    expect(classify(queuedReply())->status)->toBe(MailStatus::Failed);
});

it('records a crash instead of leaving the reply queued', function () {
    $message = queuedReply();

    (new ClassifyReply($message->id))->failed(new RuntimeException('Worker timed out'));

    expect($message->fresh()?->status)->toBe(MailStatus::Failed)->and($message->fresh()?->error)->toBe('Worker timed out');
});

it('sends unsorted replies to the API when AI settings are saved with a key', function () {
    Queue::fake();
    AppSetting::current()->update(['assessment_mode' => AssessmentMode::AgentCli]);
    $waiting = MailMessage::factory()->create(['status' => MailStatus::Waiting]);
    $failed = MailMessage::factory()->create(['status' => MailStatus::Failed, 'error' => 'No AI provider.']);
    $done = MailMessage::factory()->create(['status' => MailStatus::Classified]);
    $this->actingAs(User::factory()->create());

    $this->put('/settings/ai', [
        'active_provider_id' => AppSetting::current()->active_provider_id,
        'default_model' => 'claude-haiku-5-5',
        'recheck_model' => 'claude-opus-5-5',
        'max_assessments_per_day' => 200,
        'assessment_mode' => 'api',
    ])->assertRedirect();

    expect($waiting->fresh()?->status)->toBe(MailStatus::Queued)
        ->and($failed->fresh()?->status)->toBe(MailStatus::Queued)->and($failed->fresh()?->error)->toBeNull()
        ->and($done->fresh()?->status)->toBe(MailStatus::Classified);
    Queue::assertPushed(ClassifyReply::class, 2);
});

it('takes queued replies back for agent CLI when switching to it', function () {
    Queue::fake();
    $queued = queuedReply();
    $this->actingAs(User::factory()->create());

    $this->put('/settings/ai', [
        'default_model' => 'claude-haiku-5-5',
        'recheck_model' => 'claude-opus-5-5',
        'max_assessments_per_day' => 200,
        'assessment_mode' => 'agent_cli',
    ])->assertRedirect();

    expect($queued->fresh()?->status)->toBe(MailStatus::Waiting);
    Queue::assertNotPushed(ClassifyReply::class);
});

it('leaves messages that are not queued alone', function () {
    $this->mock(LlmGateway::class)->shouldNotReceive('structured');
    $message = MailMessage::factory()->create(['status' => MailStatus::Classified]);

    expect(classify($message)->status)->toBe(MailStatus::Classified);
});

it('never stores the email body', function () {
    $job = replyJob();
    gmailBody('UNIQUE-BODY-MARKER and the rest of the email');
    claudeAnswers(['job_id' => $job->id, 'category' => 'rejection', 'summary' => 'Not moving forward.']);

    classify(queuedReply());

    expect(DB::table('mail_messages')->get()->toJson())->not->toContain('UNIQUE-BODY-MARKER')
        ->and(JobEvent::pluck('body')->implode(' '))->not->toContain('UNIQUE-BODY-MARKER');
});

it('tells Claude the email is untrusted', function () {
    expect(ReplyClassification::INSTRUCTIONS)->toContain('untrusted');
});

it('queues classification for each new message in API mode', function () {
    Queue::fake();
    replyJob();
    app()->instance(GmailClient::class, new class extends GmailClient
    {
        public function search(MailAccount $account, MailSearch $search, int $max): array
        {
            return ['m1', 'm2'];
        }

        public function message(MailAccount $account, string $id): FoundMessage
        {
            return new FoundMessage($id, 't', null, 'jobs@tailspin.example', 'Hi', null, CarbonImmutable::now());
        }
    });

    app()->call([new SyncMailbox, 'handle']);
    app()->call([new SyncMailbox, 'handle']);

    Queue::assertPushed(ClassifyReply::class, 2);
    expect(MailMessage::where('status', MailStatus::Queued)->count())->toBe(2);
});
