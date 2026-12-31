<?php

declare(strict_types=1);

namespace App\Assessment;

use Anthropic\Beta\Messages\Batches\MessageBatchErroredResult;
use Anthropic\Beta\Messages\Batches\MessageBatchIndividualResponse;
use Anthropic\Beta\Messages\Batches\MessageBatchSucceededResult;
use Anthropic\Core\Exceptions\AnthropicException;
use App\Ai\MeteredGateway;
use App\Ai\Providers\AnthropicGateway;
use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use App\Jobs\AssessJobPosting;
use App\Models\AppSetting;
use App\Models\JobAssessment;
use App\Models\Profile;
use App\Usage\AiTask;
use App\Usage\AiUsage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Checks nobody waits for (jobs discovery found, bulk re-checks) sent in Anthropic's Batch API batches: cheaper, the
 * answers come back within 24 hours. Queued with in_batch, they are held until the queue settles, then sent together;
 * a scheduled run every five minutes sends what is held and records the answers of batches that have ended.
 */
final class BatchChecks
{
    /** Held checks go out once the newest is this old, so one discovery run makes one batch. */
    private const SETTLE_MINUTES = 5;

    /** Requests in one batch; far below the API's limits, so one request never makes the batch too big. */
    private const MOST = 1000;

    public const SENT = 'In a batch: cheaper, back within 24 hours.';

    /** Whether new checks nobody waits for go in a batch. */
    public static function on(): bool
    {
        $settings = AppSetting::current();

        return $settings->batch_checks && $settings->assessment_mode === AssessmentMode::Api;
    }

    /** When batches are off (or not in API mode): the checks held for one go out on their own, now. */
    public static function sendHeldAlone(): void
    {
        if (self::on()) {
            return;
        }
        foreach (self::held()->get(['id']) as $check) {
            $check->update(['in_batch' => false]);
            AssessJobPosting::dispatch($check->id);
        }
    }

    /** @return int how many checks were sent */
    public static function send(AnthropicGateway $gateway): int
    {
        $newest = self::held()->max('created_at');
        if (! is_string($newest) || Carbon::parse($newest)->gt(now()->subMinutes(self::SETTLE_MINUTES))) {
            return 0;
        }
        try {
            AiUse::ensureNotPaused(); // a spent budget pauses here too
        } catch (AiPaused) {
            return 0; // held; sent after the resume
        }
        $settings = AppSetting::current();
        $profile = Profile::current();
        $blocked = AssessJobPosting::blocker($settings, $profile);
        if ($blocked !== null || $settings->claude_api_key === null) {
            self::held()->update(['status' => AssessmentStatus::Failed, 'error' => $blocked]);

            return 0;
        }
        $room = $settings->max_assessments_per_day - JobAssessment::whereDate('called_at', today())->count();
        $checks = self::held()->with('jobPosting.company')->oldest('id')->limit(max(0, min($room, self::MOST)))->get();
        if ($checks->isEmpty()) {
            return 0; // the daily limit: tomorrow
        }

        $requests = [];
        $betas = [];
        foreach ($checks as $check) {
            $ask = AssessJobPosting::prompts($check, $settings, $profile);
            $request = AnthropicGateway::request($check->model, $ask['effort'], $ask['system'], $ask['user'],
                AssessmentSchema::schema());
            $requests[] = ['customID' => "check-{$check->id}", 'params' => $request['params']];
            $betas = [...$betas, ...$request['betas']];
        }
        try {
            $batch = $gateway->client()->beta->messages->batches->create(
                requests: $requests, betas: $betas === [] ? null : array_values(array_unique($betas)));
        } catch (AnthropicException $e) {
            Log::warning('Could not send a batch of checks: '.$e->getMessage());
            JobAssessment::whereIn('id', $checks->modelKeys())->update(['error' => 'The batch could not be sent: '
                .ClaudeError::explain($e).' Trying again in a few minutes.']);

            return 0;
        }
        JobAssessment::whereIn('id', $checks->modelKeys())->update(['batch_id' => $batch->id, 'called_at' => now(),
            'error' => self::SENT, 'profile_hash' => $profile->verdictHash()]);

        return $checks->count();
    }

    /**
     * Records the answers of the batches that have ended. While AI use is paused, the batches still running are
     * cancelled; their unanswered checks are held again and go out after the resume.
     *
     * @return int how many checks got their answer
     */
    public static function collect(AnthropicGateway $gateway): int
    {
        $key = AppSetting::current()->claude_api_key;
        $ids = JobAssessment::where('status', AssessmentStatus::Queued)->whereNotNull('batch_id')->distinct()
            ->pluck('batch_id');
        if ($key === null || $ids->isEmpty()) {
            return 0;
        }
        $batches = $gateway->client()->beta->messages->batches;
        $answered = 0;
        foreach ($ids as $id) {
            if (! is_string($id)) {
                continue;
            }
            try {
                $batch = $batches->retrieve($id);
                if ($batch->processingStatus !== 'ended') {
                    if (AiUse::paused() && $batch->cancelInitiatedAt === null) {
                        $batches->cancel($id);
                    }

                    continue;
                }
                foreach (self::responses($batches->resultsStream($id)) as $response) {
                    $answered += self::take($response, $id);
                }
            } catch (AnthropicException $e) {
                Log::warning("Could not read batch {$id}: ".$e->getMessage());

                continue;
            }
            self::hold(JobAssessment::where('batch_id', $id)->where('status', AssessmentStatus::Queued));
        }

        return $answered;
    }

    /**
     * Checks of a batch that ended without their answer: held again for the next batch.
     *
     * @param  Builder<JobAssessment>  $checks
     */
    private static function hold(Builder $checks): void
    {
        $checks->update(['batch_id' => null, 'called_at' => null, 'error' => null]);
    }

    /**
     * The SDK reads the lines itself only when the reply says it is JSONL; otherwise it gives the text in chunks.
     *
     * @param  iterable<mixed>  $rows
     * @return \Generator<int, MessageBatchIndividualResponse>
     */
    private static function responses(iterable $rows): \Generator
    {
        $text = '';
        foreach ($rows as $row) {
            if (is_string($row)) {
                $text .= $row;
            } elseif ($row instanceof MessageBatchIndividualResponse) {
                yield $row;
            }
        }
        foreach (explode("\n", $text) as $line) {
            if (trim($line) === '') {
                continue;
            }
            /** @var array<string, mixed> $data */
            $data = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            yield MessageBatchIndividualResponse::fromArray($data);
        }
    }

    private static function take(MessageBatchIndividualResponse $response, string $batchId): int
    {
        $check = JobAssessment::with('jobPosting.company')->where('batch_id', $batchId)
            ->where('status', AssessmentStatus::Queued)->find((int) Str::after($response->customID, 'check-'));
        if ($check === null) {
            return 0;
        }
        $result = $response->result;
        if ($result instanceof MessageBatchSucceededResult) {
            $answer = AnthropicGateway::answer($result->message);
            MeteredGateway::record($answer, AiTask::check($check), AiUsage::BATCH);
            AssessJobPosting::recordAnswer($check, $answer);

            return 1;
        }
        if ($result instanceof MessageBatchErroredResult) {
            AssessJobPosting::markFailed($check, 'Claude could not check it: '.$result->error->error->message);

            return 1;
        }

        return 0; // cancelled or expired: held again by collect()
    }

    /** @return Builder<JobAssessment> */
    private static function held(): Builder
    {
        return JobAssessment::where('status', AssessmentStatus::Queued)->where('in_batch', true)->whereNull('batch_id');
    }
}
