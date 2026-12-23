<?php

namespace App\Jobs;

use App\Assessment\ClaudeGateway;
use App\Enums\MailStatus;
use App\Mail\Gmail\GmailAuthFailed;
use App\Mail\Gmail\GmailClient;
use App\Mail\ReplyClassification;
use App\Models\AppSetting;
use App\Models\MailAccount;
use App\Models\MailMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use InvalidArgumentException;

/** API mode: Claude sorts one stored reply. The body is fetched from Gmail for this call only. */
class ClassifyReply implements ShouldQueue
{
    use Queueable;

    public int $timeout = 180;

    public function __construct(public int $mailMessageId) {}

    public function handle(ClaudeGateway $claude, GmailClient $gmail): void
    {
        $message = MailMessage::find($this->mailMessageId);
        if ($message === null || $message->status !== MailStatus::Queued) {
            return;
        }
        $settings = AppSetting::current();
        $account = MailAccount::current();
        if (blank($settings->claude_api_key)) {
            $this->markFailed($message, 'No Claude API key.');

            return;
        }
        if ($account === null) {
            $this->markFailed($message, 'Gmail is not connected.');

            return;
        }

        try {
            $jobs = ReplyClassification::activeJobs();
            $body = $gmail->body($account, $message->gmail_message_id);
            $result = $claude->structured($settings->claude_api_key, $settings->default_model, 'low',
                ReplyClassification::INSTRUCTIONS, ReplyClassification::input($message, $body, $jobs), ReplyClassification::schema());
            if (! is_array($result['data'] ?? null)) {
                $this->markFailed($message, "Claude returned no answer (stop reason: {$result['stop_reason']}).");

                return;
            }
            ReplyClassification::save($message, $result['data'], $jobs);
        } catch (GmailAuthFailed|InvalidArgumentException $e) {
            $this->markFailed($message, $e->getMessage());
        }
    }

    private function markFailed(MailMessage $message, string $error): void
    {
        $message->update(['status' => MailStatus::Failed, 'error' => $error]);
    }
}
