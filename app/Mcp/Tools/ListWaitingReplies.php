<?php

namespace App\Mcp\Tools;

use App\Enums\MailStatus;
use App\Mail\Gmail\GmailAuthFailed;
use App\Mail\Gmail\GmailClient;
use App\Mail\ReplyClassification;
use App\Models\MailAccount;
use App\Models\MailMessage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Client\RequestException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('List email replies waiting to be sorted, with the sorting instructions and the active applications. Read the instructions, then save each verdict with submit-reply-verdict.')]
class ListWaitingReplies extends Tool
{
    public function handle(Request $request, GmailClient $gmail): Response
    {
        $limit = (int) ($request->validate(['limit' => ['nullable', 'integer', 'between:1,25']])['limit'] ?? 10);
        $waiting = MailMessage::where('status', MailStatus::Waiting)->orderBy('received_at')->limit($limit)->get();
        if ($waiting->isEmpty()) {
            return Response::text('No email replies are waiting.');
        }
        $account = MailAccount::current();
        if ($account === null) {
            return Response::error('Gmail is not connected. Connect it in Settings → Email.');
        }

        $jobs = ReplyClassification::activeJobs();
        $parts = ["Instructions:\n".ReplyClassification::INSTRUCTIONS];
        try {
            foreach ($waiting as $message) {
                try {
                    $body = $gmail->body($account, $message->gmail_message_id);
                } catch (RequestException $e) {
                    // Deleted in Gmail, or a passing error: set it aside so it does not block the others.
                    $message->update(['status' => MailStatus::Failed, 'error' => 'Could not read it from Gmail (HTTP '.$e->response->status().').']);

                    continue;
                }
                $parts[] = "message_id: {$message->id}\n".ReplyClassification::input($message, $body, $jobs);
            }
        } catch (GmailAuthFailed) {
            return Response::error('Gmail access was refused. Reconnect Gmail in Settings → Email.');
        }
        if (count($parts) === 1) {
            return Response::text('The waiting replies could not be read from Gmail; they were set aside. Call list-waiting-replies again for any others.');
        }
        $more = MailMessage::where('status', MailStatus::Waiting)->count();
        if ($more > 0) {
            $parts[] = "{$more} more waiting: call list-waiting-replies again after saving these.";
        }

        return Response::text(implode("\n\n---\n\n", $parts));
    }

    public function schema(JsonSchema $schema): array
    {
        return ['limit' => $schema->integer()->description('How many replies to return, 1-25. Default 10.')];
    }
}
