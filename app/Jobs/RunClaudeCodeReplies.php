<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Assessment\AiPaused;
use App\Assessment\ClaudeCodeCli;
use App\Enums\AiAction;
use App\Enums\MailStatus;
use App\Mcp\Prompts\CheckReplies;
use App\Models\AppSetting;
use App\Models\MailMessage;
use App\Usage\AiTask;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Claude Code mode: runs Claude Code on this machine to sort the waiting replies, as if the owner had typed the command. */
class RunClaudeCodeReplies implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = ClaudeCodeCli::TIMEOUT + 60;

    public function handle(ClaudeCodeCli $cli): void
    {
        $requested = fn () => MailMessage::where('status', MailStatus::Waiting)->whereNotNull('run_requested_at');
        if (! $requested()->exists()) {
            return; // an earlier run already sorted them
        }
        RunClaudeCodeCheck::keepWaiting();

        // Sorting a reply is a small task: the default model is plenty.
        try {
            $error = $cli->run(CheckReplies::text(), AiTask::of(AiAction::Reply), AppSetting::current()->default_model);
        } catch (AiPaused) {
            return; // what is left stays marked; AiUse::resume() starts a new run for it
        }

        // What is still waiting was not sorted: say why, and let the owner try again.
        $requested()->update(['run_requested_at' => null, 'error' => $error ?? 'Claude Code finished without sorting this reply.']);
    }

    public function failed(): void
    {
        MailMessage::where('status', MailStatus::Waiting)->whereNotNull('run_requested_at')
            ->update(['run_requested_at' => null, 'error' => 'The Claude Code run stopped before it finished.']);
    }
}
