<?php

namespace App\Jobs;

use App\Ai\LlmException;
use App\Ai\LlmGateway;
use App\Enums\MailStatus;
use App\Mail\MailAuthFailed;
use App\Mail\MailProviders;
use App\Mail\ReplyClassification;
use App\Models\AppSetting;
use App\Models\MailAccount;
use App\Models\MailMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use InvalidArgumentException;
use Throwable;

/** API mode: AI sorts one stored reply. The body is fetched from the mailbox for this call only. */
class ClassifyReply implements ShouldQueue
{
    use Queueable;

    /** One attempt: failed() records a crash, and saving Settings → AI sends failed replies again. */
    public int $tries = 1;

    /** Guzzle timeout 120 s x (2 SDK retries + 1), as AssessJobPosting. Keep DB_QUEUE_RETRY_AFTER above this. */
    public int $timeout = 420;

    public function __construct(public int $mailMessageId) {}

    public function handle(LlmGateway $gateway): void
    {
        $message = MailMessage::find($this->mailMessageId);
        if ($message === null || $message->status !== MailStatus::Queued) {
            return;
        }
        $settings = AppSetting::current();
        $account = MailAccount::current();
        if (! ($settings->activeProvider?->isConfigured() ?? false)) {
            $this->markFailed($message, 'No AI provider is configured.');

            return;
        }
        if ($account === null) {
            $this->markFailed($message, 'No mailbox is connected.');

            return;
        }

        try {
            $jobs = ReplyClassification::activeJobs();
            $body = MailProviders::for($account)->body($account, $message->provider_message_id);
            $result = $gateway->structured(
                $settings->effectiveDefaultModel(),
                'low',
                ReplyClassification::INSTRUCTIONS,
                ReplyClassification::input($message, $body, $jobs),
                ReplyClassification::schema(),
            );
            if ($result['status'] !== 'ok' || ! is_array($result['data'])) {
                $this->markFailed($message, "AI returned no answer (stop reason: {$result['stop_reason']}).");

                return;
            }
            ReplyClassification::save($message, $result['data'], $jobs);
        } catch (MailAuthFailed|InvalidArgumentException|LlmException|RequestException $e) {
            $this->markFailed($message, $e->getMessage());
        }
    }

    public function failed(?Throwable $e): void
    {
        $message = MailMessage::find($this->mailMessageId);
        if ($message !== null && $message->status === MailStatus::Queued) {
            $this->markFailed($message, $e?->getMessage() ?? 'The job stopped.');
        }
    }

    private function markFailed(MailMessage $message, string $error): void
    {
        $message->update(['status' => MailStatus::Failed, 'error' => mb_substr($error, 0, 1000)]);
    }
}
