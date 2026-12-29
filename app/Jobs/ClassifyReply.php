<?php

declare(strict_types=1);

namespace App\Jobs;

use Anthropic\Core\Exceptions\AnthropicException;
use App\Assessment\AiPaused;
use App\Assessment\AiUse;
use App\Assessment\ClaudeError;
use App\Assessment\ClaudeGateway;
use App\Enums\AiAction;
use App\Enums\MailStatus;
use App\Mail\MailAuthFailed;
use App\Mail\MailProviders;
use App\Mail\ReplyClassification;
use App\Models\AppSetting;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Usage\AiTask;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use InvalidArgumentException;
use Throwable;

/** API mode: Claude sorts one stored reply. The body is fetched from the mailbox for this call only. */
class ClassifyReply implements ShouldQueue
{
    use Queueable;

    /** One attempt: failed() records a crash, and saving Settings → Claude sends failed replies again. */
    public int $tries = 1;

    /** Guzzle timeout 120 s x (2 SDK retries + 1), as AssessJobPosting. Keep DB_QUEUE_RETRY_AFTER above this. */
    public int $timeout = 420;

    public function __construct(public int $mailMessageId) {}

    public function handle(ClaudeGateway $claude): void
    {
        $message = MailMessage::find($this->mailMessageId);
        if ($message === null || $message->status !== MailStatus::Queued) {
            return;
        }
        if (AiUse::paused()) {
            return; // stays as it is; AiUse::resume() sends it again
        }
        $settings = AppSetting::current();
        $account = MailAccount::current();
        if (blank($settings->claude_api_key)) {
            $this->markFailed($message, 'No Claude API key.');

            return;
        }
        if ($account === null) {
            $this->markFailed($message, 'No mailbox is connected.');

            return;
        }

        try {
            $jobs = ReplyClassification::activeJobs();
            $body = MailProviders::for($account)->body($account, $message->provider_message_id);
            $result = $claude->structured($settings->claude_api_key, $settings->default_model, 'low',
                ReplyClassification::INSTRUCTIONS, ReplyClassification::input($message, $body, $jobs),
                ReplyClassification::schema(), AiTask::of(AiAction::Reply));
            if (! is_array($result['data'])) {
                $this->markFailed($message, "Claude returned no answer (stop reason: {$result['stop_reason']}).");

                return;
            }
            ReplyClassification::save($message, $result['data'], $jobs);
        } catch (AiPaused) {
            return;
        } catch (MailAuthFailed|InvalidArgumentException|AnthropicException|RequestException $e) {
            $this->markFailed($message, ClaudeError::explain($e));
        }
    }

    public function failed(?Throwable $e): void
    {
        $message = MailMessage::find($this->mailMessageId);
        if ($message !== null && $message->status === MailStatus::Queued) {
            $this->markFailed($message, ClaudeError::explain($e));
        }
    }

    private function markFailed(MailMessage $message, string $error): void
    {
        $message->update(['status' => MailStatus::Failed, 'error' => mb_substr($error, 0, 1000)]);
    }
}
