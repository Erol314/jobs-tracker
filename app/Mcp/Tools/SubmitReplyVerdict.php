<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\MailStatus;
use App\Enums\ReplyCategory;
use App\Mail\ReplyClassification;
use App\Models\MailMessage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Save the verdict for one waiting email reply: which application it is about (or null) and what kind of reply it is. The job page shows it at once; stage changes stay suggestions for the owner.')]
class SubmitReplyVerdict extends Tool
{
    use ExactProperty;

    public function handle(Request $request): Response
    {
        $input = $request->validate([
            'message_id' => ['required', 'integer'],
            'job_id' => ['present', 'nullable', 'integer'],
            'category' => ['required', Rule::enum(ReplyCategory::class)],
            'summary' => ['required', 'string', 'max:300'],
        ]);

        $id = $request->integer('message_id');
        $message = MailMessage::whereKey($id)->first();
        if ($message === null || $message->status !== MailStatus::Waiting) {
            return Response::error("Reply {$id} is not waiting. Call list-waiting-replies for the current ones.");
        }
        try {
            ReplyClassification::save($message, $input, ReplyClassification::activeJobs());
        } catch (InvalidArgumentException $e) {
            return Response::error($e->getMessage().' Use a job id from the list, or null.');
        }
        $left = MailMessage::where('status', MailStatus::Waiting)->count();
        $saved = $message->job_posting_id === null
            ? 'not about an active application'
            : "job #{$message->job_posting_id}, ".($message->category->value ?? 'no category');

        return Response::text("Saved: {$saved}. {$left} reply(ies) still waiting.");
    }

    #[\Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'message_id' => $schema->integer()->description('From list-waiting-replies.')->required(),
            'job_id' => $schema->integer()->description('The application\'s id from the list, or null.')->required(),
            'category' => $schema->string()->enum(array_column(ReplyCategory::cases(), 'value'))->required(),
            'summary' => $schema->string()->description('One sentence, at most 200 characters.')->required(),
        ];
    }

    /** job_id may be null, which the schema builder cannot express. */
    #[\Override]
    public function toArray(): array
    {
        $tool = parent::toArray();
        $tool['inputSchema'] = self::withProperty($tool['inputSchema'] ?? [], 'job_id', [
            ...ReplyClassification::JOB_ID,
            'description' => 'The application\'s id from the list, or null when the email is about none of them.',
        ]);

        return $tool;
    }
}
