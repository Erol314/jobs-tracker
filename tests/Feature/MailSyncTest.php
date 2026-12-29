<?php

declare(strict_types=1);

use App\Enums\AssessmentMode;
use App\Enums\MailStatus;
use App\Enums\Stage;
use App\Jobs\ClassifyReply;
use App\Jobs\RunClaudeCodeReplies;
use App\Jobs\SyncMailbox;
use App\Mail\FoundMessage;
use App\Mail\Gmail\GmailClient;
use App\Mail\Gmail\GmailQuery;
use App\Mail\MailAuthFailed;
use App\Mail\MailSearch;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\JobPosting;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;

function activeJob(string $company = 'Tailspin Travel', Stage $stage = Stage::Applied, ?CarbonImmutable $createdAt = null, ?CarbonImmutable $postedAt = null): JobPosting
{
    $job = JobPosting::create([
        'title' => 'Senior PHP Engineer',
        'description' => 'PHP',
        'company_id' => Company::findOrCreateByName($company)->id,
        'stage' => $stage,
        'posted_at' => $postedAt,
    ]);
    if ($createdAt !== null) {
        $job->forceFill(['created_at' => $createdAt])->save();
    }

    return $job;
}

function gmailMessage(string $id): FoundMessage
{
    return new FoundMessage($id, "t-{$id}", 'Tailspin Travel Hiring', 'jobs@tailspin.example', 'Your application', 'Thanks for applying', CarbonImmutable::parse('2026-12-20 10:00'));
}

/** A GmailClient double that returns the given IDs and records the queries it was asked. */
function fakeGmail(array $ids = [], ?Closure $make = null): object
{
    $fake = new class($ids, $make) extends GmailClient
    {
        /** @var list<string> */
        public array $queries = [];

        public function __construct(private array $ids, private ?Closure $make) {}

        #[Override]
        public function search(MailAccount $account, MailSearch $search, int $max): array
        {
            $this->queries[] = (string) GmailQuery::build($search);

            return $this->ids;
        }

        #[Override]
        public function message(MailAccount $account, string $id): FoundMessage
        {
            return $this->make !== null ? ($this->make)($id) : gmailMessage($id);
        }
    };
    app()->instance(GmailClient::class, $fake);

    return $fake;
}

/** @param  array<model-property<MailAccount>, mixed>  $attributes */
function connectGmail(array $attributes = []): MailAccount
{
    return MailAccount::create($attributes + ['provider' => 'gmail', 'email' => 'marko@example.test', 'refresh_token' => 'rt']);
}

function runMailSync(): void
{
    app()->call([new SyncMailbox, 'handle']);
}

beforeEach(fn () => CarbonImmutable::setTestNow('2026-12-23 12:00'));

it('does nothing without a connected account', function () {
    activeJob();
    $gmail = fakeGmail(['m1']);

    runMailSync();

    expect($gmail->queries)->toBe([])->and(MailMessage::count())->toBe(0);
});

it('asks Gmail nothing when no job is in an active stage', function () {
    connectGmail();
    activeJob(stage: Stage::Inbox);
    activeJob('Contoso Logistics', Stage::Closed);
    $gmail = fakeGmail(['m1']);

    runMailSync();

    expect($gmail->queries)->toBe([])->and(MailAccount::sole()->last_synced_at)->not->toBeNull()
        ->and(MailAccount::sole()->last_check_result)->toBe(SyncMailbox::NOTHING_TO_WATCH);
});

it('stores new messages once, even when the search returns them again', function () {
    connectGmail();
    activeJob();
    fakeGmail(['m1', 'm2']);

    runMailSync();
    runMailSync();

    expect(MailMessage::count())->toBe(2);
    $message = MailMessage::where('provider_message_id', 'm1')->sole();
    expect($message->thread_id)->toBe('t-m1')
        ->and($message->from_name)->toBe('Tailspin Travel Hiring')
        ->and($message->from_email)->toBe('jobs@tailspin.example')
        ->and($message->subject)->toBe('Your application')
        ->and($message->snippet)->toBe('Thanks for applying')
        ->and($message->received_at->toDateTimeString())->toBe('2026-12-20 10:00:00');
});

it('searches for every active application\'s company', function () {
    connectGmail();
    activeJob('Tailspin Travel', Stage::Applied);
    activeJob('Fabrikam Health', Stage::Interviewing);
    activeJob('Northwind Payments', Stage::Offer);
    activeJob('Contoso Logistics', Stage::ToApply);
    $gmail = fakeGmail();

    runMailSync();

    expect($gmail->queries[0])->toContain('"Tailspin Travel"')->toContain('"Fabrikam Health"')->toContain('"Northwind Payments"')
        ->toContain('"Contoso Logistics"'); // To apply: a "thanks for applying" email moves it to Applied
});

it('leaves To apply out while the application-sent rule is off', function () {
    AppSetting::current()->update(['stage_rules' => ['application_sent' => ['mode' => 'off']]]);
    connectGmail();
    activeJob('Tailspin Travel', Stage::Applied);
    activeJob('Contoso Logistics', Stage::ToApply);
    $gmail = fakeGmail();

    runMailSync();

    expect($gmail->queries[0])->toContain('"Tailspin Travel"')->not->toContain('Contoso');
});

it('searches back to the earliest posting date on the first run', function () {
    connectGmail();
    activeJob(postedAt: CarbonImmutable::parse('2026-12-01 08:00'));
    activeJob('Fabrikam Health', postedAt: CarbonImmutable::parse('2026-12-10 08:00'));
    $gmail = fakeGmail();

    runMailSync();

    expect($gmail->queries[0])->toStartWith('after:'.CarbonImmutable::parse('2026-12-01 08:00')->timestamp.' ');
});

it('searches 60 days back for a job added by hand, even if it was added today', function () {
    connectGmail();
    activeJob(createdAt: CarbonImmutable::parse('2026-12-23 11:00'));
    $gmail = fakeGmail();

    runMailSync();

    expect($gmail->queries[0])->toStartWith('after:'.CarbonImmutable::parse('2026-10-24 12:00')->timestamp.' ');
});

it('searches at most 60 days back', function () {
    connectGmail();
    activeJob(postedAt: CarbonImmutable::parse('2026-06-01'));
    $gmail = fakeGmail();

    runMailSync();

    expect($gmail->queries[0])->toStartWith('after:'.CarbonImmutable::parse('2026-10-24 12:00')->timestamp.' ');
});

it('searches older mail for a company that became active after the last check', function () {
    connectGmail(['last_synced_at' => CarbonImmutable::parse('2026-12-23 11:00'), 'watched_companies' => ['tailspin travel']]);
    activeJob();
    activeJob('Synmatch AI (recruiter for an unnamed client)', postedAt: CarbonImmutable::parse('2026-12-01 08:00'));
    $gmail = fakeGmail();

    runMailSync();

    expect($gmail->queries)->toBe([
        'after:'.CarbonImmutable::parse('2026-12-23 10:00')->timestamp.' -in:sent -in:chats -category:promotions -category:social {"Tailspin Travel"}',
        'after:'.CarbonImmutable::parse('2026-12-01 08:00')->timestamp.' -in:sent -in:chats -category:promotions -category:social {"Synmatch AI"}',
    ])->and(MailAccount::sole()->watched_companies)->toBe(['tailspin travel', 'synmatch ai']);

    runMailSync();

    expect($gmail->queries)->toHaveCount(3)
        ->and($gmail->queries[2])->toContain('{"Tailspin Travel" "Synmatch AI"}');
});

it('says what each check found', function () {
    connectGmail();
    activeJob();
    activeJob('Fabrikam Health');
    fakeGmail(['m1', 'm2']);

    runMailSync();
    expect(MailAccount::sole()->last_check_result)->toBe('Looked for 2 companies: 2 new messages.');

    runMailSync();
    expect(MailAccount::sole()->last_check_result)->toBe('Looked for 2 companies: nothing new.');
});

it('searches from an hour before the last check afterwards', function () {
    connectGmail(['last_synced_at' => CarbonImmutable::parse('2026-12-23 11:00'), 'watched_companies' => ['tailspin travel']]);
    activeJob();
    $gmail = fakeGmail();

    runMailSync();

    expect($gmail->queries[0])->toStartWith('after:'.CarbonImmutable::parse('2026-12-23 10:00')->timestamp.' ')
        ->and(MailAccount::sole()->last_synced_at?->toDateTimeString())->toBe('2026-12-23 12:00:00');
});

it('leaves messages waiting in Claude Code mode', function () {
    Queue::fake();
    AppSetting::current()->update(['assessment_mode' => AssessmentMode::ClaudeCode]);
    connectGmail();
    activeJob();
    fakeGmail(['m1']);

    runMailSync();

    expect(MailMessage::sole()->status)->toBe(MailStatus::Waiting);
});

it('records a refused Google grant and stops checking', function () {
    connectGmail();
    activeJob();
    $gmail = new class extends GmailClient
    {
        public int $calls = 0;

        #[Override]
        public function search(MailAccount $account, MailSearch $search, int $max): array
        {
            $this->calls++;
            throw new MailAuthFailed('invalid_grant');
        }
    };
    app()->instance(GmailClient::class, $gmail);

    runMailSync();
    runMailSync();

    expect(MailAccount::sole()->last_error)->toBe('Access to the mailbox was refused (invalid_grant). Reconnect it.')
        ->and(MailAccount::sole()->last_synced_at)->toBeNull()
        ->and($gmail->calls)->toBe(1);
});

it('stores the oldest 100 new messages and finishes the rest on the next run', function () {
    connectGmail(['last_synced_at' => CarbonImmutable::parse('2026-12-23 11:00')]);
    activeJob();
    $ids = array_map(fn (int $i) => sprintf('m%03d', $i), range(150, 1)); // newest first, as Gmail lists them
    $gmail = fakeGmail($ids);

    runMailSync();

    expect(MailMessage::count())->toBe(100)
        ->and(MailMessage::where('provider_message_id', 'm001')->exists())->toBeTrue()
        ->and(MailMessage::where('provider_message_id', 'm150')->exists())->toBeFalse()
        ->and(MailAccount::sole()->last_synced_at?->toDateTimeString())->toBe('2026-12-23 11:00:00')
        ->and(MailAccount::sole()->last_check_result)->toBe('Looked for 1 company: 100 new messages, more on the next check.');

    runMailSync();

    expect(MailMessage::count())->toBe(150)
        ->and($gmail->queries[1])->toBe($gmail->queries[0])
        ->and(MailAccount::sole()->last_synced_at?->toDateTimeString())->toBe('2026-12-23 12:00:00');
});

it('is scheduled hourly', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'mail:sync'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('0 * * * *');
});

it('runs from the command line', function () {
    connectGmail();
    activeJob();
    fakeGmail(['m1']);

    $this->artisan('mail:sync')->assertSuccessful();

    expect(MailMessage::count())->toBe(1);
});

it('checks now from settings and says what it found', function () {
    $this->actingAs(User::factory()->create());
    connectGmail();
    activeJob();
    fakeGmail(['m1']);
    Queue::fake([ClassifyReply::class]); // sorting stays queued; the check itself runs at once

    $this->post('/mail/check')->assertRedirect(route('email-settings.edit'))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Looked for 1 company: 1 new message.');

    expect(MailMessage::count())->toBe(1);
});

it('checks now from the replies page and comes back to it', function () {
    $this->actingAs(User::factory()->create());
    connectGmail();
    activeJob();
    fakeGmail(['m1']);
    Queue::fake([ClassifyReply::class]);

    $this->from(route('replies.index'))->post('/mail/check')->assertRedirect(route('replies.index'))
        ->assertInertiaFlash('toast.message', 'Looked for 1 company: 1 new message.');
});

it('says so when there is nothing to look for', function () {
    $this->actingAs(User::factory()->create());
    connectGmail();
    activeJob(stage: Stage::Inbox);

    $this->post('/mail/check')
        ->assertInertiaFlash('toast.message', SyncMailbox::NOTHING_TO_WATCH);
});

it('reports a refused mailbox when checking now', function () {
    $this->actingAs(User::factory()->create());
    connectGmail();
    activeJob();
    app()->instance(GmailClient::class, new class extends GmailClient
    {
        #[Override]
        public function search(MailAccount $account, MailSearch $search, int $max): array
        {
            throw new MailAuthFailed('invalid_grant');
        }
    });

    $this->post('/mail/check')->assertInertiaFlash('toast.type', 'error')
        ->assertInertiaFlash('toast.message', 'Access to the mailbox was refused (invalid_grant). Reconnect it.');
});

it('links a new message to the job whose company it names', function () {
    connectGmail();
    $tailspin = activeJob();
    activeJob('Fabrikam Health');
    fakeGmail(['m1']);

    runMailSync();

    expect(MailMessage::sole()->job_posting_id)->toBe($tailspin->id);
});

it('links a new message by the sender\'s domain', function () {
    connectGmail();
    activeJob();
    $synmatch = activeJob('Synmatch AI (recruiter for an unnamed client)');
    fakeGmail(['m1', 'm2', 'm3'], fn (string $id) => new FoundMessage($id, null, 'Ana', match ($id) {
        'm1' => 'ana@synmatch.ai', 'm2' => 'ana@mail.synmatch.app', 'm3' => 'ana@gmail.com',
        default => throw new UnexpectedValueException("No sender for {$id}"),
    }, 'Your application', 'Hi Marko', CarbonImmutable::parse('2026-12-20 10:00')));

    runMailSync();

    expect(MailMessage::pluck('job_posting_id', 'provider_message_id')->sortKeys()->all())
        ->toBe(['m1' => $synmatch->id, 'm2' => $synmatch->id, 'm3' => null]);
});

it('links a new message to the only company searched for', function () {
    connectGmail();
    $northwind = activeJob('Northwind Payments');
    fakeGmail(['m1']); // names Tailspin, but Gmail found it in a search for Northwind only

    runMailSync();

    expect(MailMessage::sole()->job_posting_id)->toBe($northwind->id);
});

it('links nothing when more than one job could match', function () {
    connectGmail();
    activeJob();
    activeJob(stage: Stage::Interviewing);
    fakeGmail(['m1']);

    runMailSync();

    expect(MailMessage::sole()->job_posting_id)->toBeNull();
});

it('starts Claude Code to sort new replies in Claude Code mode', function () {
    Queue::fake();
    AppSetting::current()->update(['assessment_mode' => AssessmentMode::ClaudeCode]);
    connectGmail();
    activeJob();
    fakeGmail(['m1']);

    runMailSync();

    Queue::assertPushed(RunClaudeCodeReplies::class, 1);
    expect(MailMessage::sole()->run_requested_at)->not->toBeNull();

    runMailSync(); // nothing new: no run

    Queue::assertPushed(RunClaudeCodeReplies::class, 1);
});

it('does not start Claude Code in API mode', function () {
    Queue::fake();
    AppSetting::current()->update(['assessment_mode' => AssessmentMode::Api, 'claude_api_key' => 'sk-test']);
    connectGmail();
    activeJob();
    fakeGmail(['m1']);

    runMailSync();

    Queue::assertNotPushed(RunClaudeCodeReplies::class);
    Queue::assertPushed(ClassifyReply::class);
});
