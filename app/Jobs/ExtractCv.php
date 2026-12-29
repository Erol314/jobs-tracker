<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Assessment\AiPaused;
use App\Assessment\ClaudeError;
use App\Assessment\ClaudeGateway;
use App\Cv\CvExtraction;
use App\Enums\AiAction;
use App\Enums\AssessmentMode;
use App\Models\AppSetting;
use App\Models\CvVersion;
use App\Usage\AiTask;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** API mode: asks Claude to read one CV version. In Claude Code mode the MCP tools do this instead. */
class ExtractCv implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    /** @param  bool  $onlyIfUnread  skip a CV that was read meanwhile: resuming AI use may queue the same one twice */
    public function __construct(public int $cvVersionId, public bool $onlyIfUnread = false) {}

    /** Queue it when the API can be used; otherwise Claude Code reads the CV at the next check (it has no details yet). */
    public static function queueIfApi(CvVersion $version): void
    {
        $settings = AppSetting::current();
        if ($settings->assessment_mode === AssessmentMode::Api && filled($settings->claude_api_key)) {
            $version->startReading();
            self::dispatch($version->id);
        }
    }

    public function handle(ClaudeGateway $gateway): void
    {
        $version = CvVersion::find($this->cvVersionId);
        $settings = AppSetting::current();
        if ($version === null || blank($settings->claude_api_key)
            || ($this->onlyIfUnread && $version->details !== null)) {
            return;
        }

        try {
            $result = $gateway->structured($settings->claude_api_key, $settings->default_model, 'low',
                CvExtraction::INSTRUCTIONS, $version->text, CvExtraction::schema(), AiTask::of(AiAction::CvRead));
        } catch (AiPaused) {
            $version->touch(); // still unread; AiUse::resume() sends again what was held since the pause

            return;
        }

        if (is_array($result['data'])) {
            CvExtraction::save($version, $result['data']);
            SuggestKeywords::dispatch($version->id);
        } else {
            $version->update(['read_error' => __('Claude gave no usable answer. Try again.')]);
        }
    }

    /** The CV pages say what went wrong, instead of "reading" until someone gives up. */
    public function failed(?Throwable $e): void
    {
        CvVersion::find($this->cvVersionId)?->update(['read_error' => ClaudeError::explain($e)]);
    }
}
