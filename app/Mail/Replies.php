<?php

declare(strict_types=1);

namespace App\Mail;

use App\Assessment\AiUse;
use App\Enums\AssessmentMode;
use App\Enums\MailStatus;
use App\Jobs\ClassifyReply;
use App\Jobs\RunClaudeCodeReplies;
use App\Models\AppSetting;
use App\Models\MailMessage;

final class Replies
{
    /**
     * Hands the replies not yet sorted (waiting, queued or failed) to the current mode: the API when it has a key,
     * otherwise Claude Code. Called when Settings → Claude is saved.
     *
     * @return int how many replies were handed over
     */
    public static function resume(): int
    {
        $settings = AppSetting::current();
        $toApi = $settings->assessment_mode === AssessmentMode::Api && filled($settings->claude_api_key);
        // Queued replies already have a job on the queue: only Claude Code mode takes them back.
        $from = $toApi ? [MailStatus::Waiting, MailStatus::Failed] : [MailStatus::Queued, MailStatus::Failed];
        $messages = MailMessage::whereIn('status', $from)->get();
        foreach ($messages as $message) {
            $message->update(['status' => $toApi ? MailStatus::Queued : MailStatus::Waiting, 'error' => null]);
            if ($toApi) {
                ClassifyReply::dispatch($message->id);
            }
        }

        return $messages->count();
    }

    /**
     * Claude Code mode: starts Claude Code on this machine to sort the waiting replies, as if the owner had typed the
     * command. They show as "being read" until the run saves a verdict or gives up. While AI use is paused they are
     * only marked: the run starts when the owner resumes (AiUse::resume).
     *
     * @return int how many replies it was started for
     */
    public static function sortInClaudeCode(): int
    {
        $count = MailMessage::where('status', MailStatus::Waiting)->update(['run_requested_at' => now(), 'error' => null]);
        if ($count > 0 && ! AiUse::paused()) { // else AiUse::resume() starts it
            RunClaudeCodeReplies::dispatch();
        }

        return $count;
    }
}
