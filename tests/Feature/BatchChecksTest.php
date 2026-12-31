<?php

declare(strict_types=1);

use App\Ai\Providers\AnthropicGateway;
use App\Assessment\AiUse;
use App\Assessment\Assessments;
use App\Assessment\BatchChecks;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Jobs\AssessJobPosting;
use App\Models\AiCall;
use App\Models\AppSetting;
use App\Models\JobPosting;
use App\Models\Profile;
use App\Models\User;
use App\Usage\AiUsage;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Psr\Http\Message\RequestInterface;

beforeEach(function () {
    Queue::fake();
    anthropicPrices();
    Profile::current()->update(['residence_country' => 'RS', 'citizenships' => ['RS'], 'cv_text' => 'PHP developer']);
    AppSetting::current()->update(['claude_api_key' => 'sk-ant-test', 'assessment_mode' => AssessmentMode::Api,
        'batch_checks' => true, 'default_model' => 'claude-haiku-5-5']);
});

/**
 * The API answers these, in order; returns what was asked.
 *
 * @param  list<Response>  $responses
 * @return ArrayObject<int, array{request: RequestInterface}>
 */
function anthropicAnswers(array $responses): ArrayObject
{
    $asked = new ArrayObject;
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($asked));
    app()->bind(GuzzleClient::class, fn () => new GuzzleClient(['handler' => $stack]));

    return $asked;
}

function batchJson(string $status, ?string $cancelAt = null): Response
{
    return new Response(200, ['Content-Type' => 'application/json'], json_encode([
        'id' => 'msgbatch_1', 'type' => 'message_batch', 'processing_status' => $status,
        'request_counts' => ['processing' => 0, 'succeeded' => 0, 'errored' => 0, 'canceled' => 0, 'expired' => 0],
        'created_at' => '2026-12-30T10:00:00Z', 'expires_at' => '2026-12-31T10:00:00Z', 'ended_at' => null,
        'archived_at' => null, 'cancel_initiated_at' => $cancelAt, 'results_url' => null,
    ], JSON_THROW_ON_ERROR));
}

/** @param  list<array<string, mixed>>  $lines */
function batchResults(array $lines, string $type = 'application/x-jsonl'): Response
{
    return new Response(200, ['Content-Type' => $type],
        implode("\n", array_map(fn ($l) => json_encode($l, JSON_THROW_ON_ERROR), $lines))."\n");
}

function batchAnswer(int $checkId): array
{
    return ['custom_id' => "check-{$checkId}", 'result' => ['type' => 'succeeded', 'message' => [
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-haiku-5-5',
        'content' => [['type' => 'text', 'text' => json_encode(fullAnswer(), JSON_THROW_ON_ERROR)]],
        'stop_reason' => 'end_turn', 'stop_sequence' => null,
        'usage' => ['input_tokens' => 1_000_000, 'output_tokens' => 0],
    ]]];
}

function heldJob(string $title = 'Laravel Developer'): JobPosting
{
    return JobPosting::create(['source' => 'remotive', 'title' => $title, 'description' => 'PHP, remote']);
}

it('holds found jobs for a batch, and checks a job added by hand at once', function () {
    $found = Assessments::queue(heldJob(), canWait: true);
    $byHand = Assessments::queue(heldJob('By hand'));

    expect($found->in_batch)->toBeTrue()->and($byHand->in_batch)->toBeFalse();
    Queue::assertPushed(AssessJobPosting::class, 1);
    Queue::assertPushed(AssessJobPosting::class, fn ($job) => $job->assessmentId === $byHand->id);

    AppSetting::current()->update(['batch_checks' => false]);
    expect(Assessments::queue(heldJob('Off'), canWait: true)->in_batch)->toBeFalse();
});

it('sends the held checks in one batch once the queue has settled', function () {
    $a = Assessments::queue(heldJob(), canWait: true);
    $b = Assessments::queue(heldJob('Second'), canWait: true);
    $asked = anthropicAnswers([batchJson('in_progress')]);

    expect(BatchChecks::send(app(AnthropicGateway::class)))->toBe(0); // just queued: more may come
    $this->travel(6)->minutes();
    expect(BatchChecks::send(app(AnthropicGateway::class)))->toBe(2);

    $body = json_decode((string) $asked[0]['request']->getBody(), true);
    expect($asked[0]['request']->getUri()->getPath())->toBe('/v1/messages/batches')
        ->and(array_column($body['requests'], 'custom_id'))->toBe(["check-{$a->id}", "check-{$b->id}"])
        ->and($body['requests'][0]['params']['model'])->toBe('claude-haiku-5-5')
        ->and($a->fresh()?->batch_id)->toBe('msgbatch_1')
        ->and($a->fresh()?->error)->toBe(BatchChecks::SENT)
        ->and($a->fresh()?->called_at)->not->toBeNull();
});

it('sends no more than the daily limit leaves, and nothing while AI use is paused', function () {
    AppSetting::current()->update(['max_assessments_per_day' => 1]);
    Assessments::queue(heldJob(), canWait: true);
    Assessments::queue(heldJob('Second'), canWait: true);
    $this->travel(6)->minutes();
    AiUse::pause();

    expect(BatchChecks::send(app(AnthropicGateway::class)))->toBe(0);

    AiUse::resume();
    Queue::assertPushed(AssessJobPosting::class, 0); // held for the batch, not sent alone on resume
    $asked = anthropicAnswers([batchJson('in_progress')]);

    expect(BatchChecks::send(app(AnthropicGateway::class)))->toBe(1)
        ->and(count(json_decode((string) $asked[0]['request']->getBody(), true)['requests']))->toBe(1);
});

it('records the answers of an ended batch at the batch price', function () {
    $check = Assessments::queue(heldJob(), canWait: true);
    $check->update(['batch_id' => 'msgbatch_1', 'called_at' => now(), 'error' => BatchChecks::SENT]);
    anthropicAnswers([batchJson('ended'), batchResults([batchAnswer($check->id)])]);

    expect(BatchChecks::collect(app(AnthropicGateway::class)))->toBe(1);

    $check->refresh();
    expect($check->status)->toBe(AssessmentStatus::Done)
        ->and($check->fit_score)->not->toBeNull()
        ->and(AiCall::sole()->via)->toBe(AiUsage::BATCH)
        // 1M Haiku 5.5 tokens: the long tier, $0.50, at half price.
        ->and(AiCall::sole()->cost_usd)->toEqualWithDelta(0.25, 1e-9);
});

it('fails an errored check, and holds a cancelled or expired one for the next batch', function () {
    [$errored, $cancelled, $expired] = collect(['A', 'B', 'C'])->map(function (string $title) {
        $check = Assessments::queue(heldJob($title), canWait: true);
        $check->update(['batch_id' => 'msgbatch_1', 'called_at' => now()]);

        return $check;
    })->all();
    anthropicAnswers([batchJson('ended'), batchResults([
        ['custom_id' => "check-{$errored->id}", 'result' => ['type' => 'errored', 'error' => [
            'type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'Prompt is too long'],
        ]]],
        ['custom_id' => "check-{$cancelled->id}", 'result' => ['type' => 'canceled']],
        ['custom_id' => "check-{$expired->id}", 'result' => ['type' => 'expired']],
    ], 'application/binary')]); // read line by line even when the reply doesn't say JSONL

    BatchChecks::collect(app(AnthropicGateway::class));

    expect($errored->fresh()?->status)->toBe(AssessmentStatus::Failed)
        ->and($errored->fresh()?->error)->toContain('Prompt is too long')
        ->and($cancelled->fresh()?->only(['status', 'batch_id', 'called_at']))
        ->toBe(['status' => AssessmentStatus::Queued, 'batch_id' => null, 'called_at' => null])
        ->and($expired->fresh()?->batch_id)->toBeNull();
});

it('cancels a running batch while AI use is paused', function () {
    $check = Assessments::queue(heldJob(), canWait: true);
    $check->update(['batch_id' => 'msgbatch_1', 'called_at' => now()]);
    AiUse::pause();
    $asked = anthropicAnswers([batchJson('in_progress'), batchJson('canceling', '2026-12-30T10:05:00Z')]);

    BatchChecks::collect(app(AnthropicGateway::class));

    expect($asked[1]['request']->getUri()->getPath())->toBe('/v1/messages/batches/msgbatch_1/cancel')
        ->and($check->fresh()?->batch_id)->toBe('msgbatch_1'); // its answer or cancel comes when the batch ends
});

it('sends the held checks on their own when batches are turned off', function () {
    $this->actingAs(User::factory()->create());
    $held = Assessments::queue(heldJob(), canWait: true);

    $this->put(route('claude-settings.update'), ['default_model' => 'claude-haiku-5-5',
        'recheck_model' => 'claude-opus-5-5', 'max_assessments_per_day' => 50, 'assessment_mode' => 'api',
        'batch_checks' => false])->assertRedirect();

    expect($held->fresh()?->in_batch)->toBeFalse();
    Queue::assertPushed(AssessJobPosting::class, fn ($job) => $job->assessmentId === $held->id);
});

it('shows a check in a batch on the board and the job page', function () {
    $this->actingAs(User::factory()->create());
    $check = Assessments::queue(heldJob(), canWait: true);

    $this->get(route('board'))->assertInertia(fn (Assert $page) => $page
        ->where('lanes.inbox.0.assessment_in_batch', true));
    $this->get(route('jobs.show', $check->job_posting_id))
        ->assertInertia(fn (Assert $page) => $page->where('assessments.0.in_batch', true));
});

it('runs the batch check every five minutes', function () {
    $events = collect(app(Schedule::class)->events());

    expect($events->contains(fn ($e) => str_contains($e->command ?? '', 'ai:batches')
        && $e->expression === '*/5 * * * *'))->toBeTrue();
});
