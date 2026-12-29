<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Assessment\AiUse;
use App\Enums\MailStatus;
use App\Mail\MailAuthFailed;
use App\Mail\MailProviders;
use App\Mail\ReplyClassification;
use App\Models\MailAccount;
use App\Models\MailMessage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

#[IsReadOnly]
#[Description('List email replies waiting to be sorted, with the sorting instructions and the active applications. Read the instructions, then save each verdict with submit-reply-verdict.')]
class ListWaitingReplies extends Tool
{
    public function handle(Request $request): Response
    {
        if (AiUse::paused()) {
            return Response::error(AiUse::PAUSED_FOR_AGENTS);
        }
        $request->validate(['limit' => ['nullable', 'integer', 'between:1,25']]);
        $limit = $request->integer('limit', 10);
        $waiting = MailMessage::where('status', MailStatus::Waiting)->orderBy('received_at')->limit($limit)->get();
        if ($waiting->isEmpty()) {
            return Response::text('No email replies are waiting.');
        }
        $account = MailAccount::current();
        if ($account === null) {
            return Response::error('No mailbox is connected. Connect one in Settings → Email.');
        }

        $provider = MailProviders::for($account);
        $jobs = ReplyClassification::activeJobs();
        $parts = ["Instructions:\n".ReplyClassification::INSTRUCTIONS];
        try {
            foreach ($waiting as $message) {
                try {
                    $body = $provider->body($account, $message->provider_message_id);
                } catch (MailAuthFailed $e) {
                    throw $e;
                } catch (Throwable $e) {
                    // Deleted in the mailbox, or a passing error: set it aside so it does not block the others.
                    $message->update(['status' => MailStatus::Failed, 'error' => 'Could not read it from the mailbox: '.mb_substr($e->getMessage(), 0, 300)]);

                    continue;
                }
                $parts[] = "message_id: {$message->id}\n".ReplyClassification::input($message, $body, $jobs);
            }
        } catch (MailAuthFailed) {
            return Response::error('Access to the mailbox was refused. Reconnect it in Settings → Email.');
        }
        if (count($parts) === 1) {
            return Response::text('The waiting replies could not be read from the mailbox; they were set aside. Call list-waiting-replies again for any others.');
        }
        $more = MailMessage::where('status', MailStatus::Waiting)->count();
        if ($more > 0) {
            $parts[] = "{$more} more waiting: call list-waiting-replies again after saving these.";
        }

        return Response::text(implode("\n\n---\n\n", $parts));
    }

    #[\Override]
    public function schema(JsonSchema $schema): array
    {
        return ['limit' => $schema->integer()->description('How many replies to return, 1-25. Default 10.')];
    }
}
