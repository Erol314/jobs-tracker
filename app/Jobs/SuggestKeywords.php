<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Assessment\AiPaused;
use App\Assessment\ClaudeError;
use App\Assessment\ClaudeGateway;
use App\Cv\KeywordSuggestions;
use App\Enums\AiAction;
use App\Enums\AssessmentMode;
use App\Models\AppSetting;
use App\Models\CvVersion;
use App\Models\Profile;
use App\Usage\AiTask;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** API mode: asks Claude for search keywords from one CV version's details. In Claude Code mode the MCP tools do this. */
class SuggestKeywords implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    /** @param  bool  $onlyIfMissing  skip a CV that has some by now: resuming AI use may queue the same one twice */
    public function __construct(public int $cvVersionId, public bool $onlyIfMissing = false) {}

    public static function apiAvailable(): bool
    {
        $settings = AppSetting::current();

        return $settings->assessment_mode === AssessmentMode::Api && filled($settings->claude_api_key);
    }

    public function handle(ClaudeGateway $gateway): void
    {
        $version = CvVersion::find($this->cvVersionId);
        $settings = AppSetting::current();
        if ($version === null || $version->details === null || blank($settings->claude_api_key)
            || ($this->onlyIfMissing && $version->keyword_suggestions !== null)) {
            return;
        }
        try {
            $result = $gateway->structured($settings->claude_api_key, $settings->default_model, 'low',
                KeywordSuggestions::INSTRUCTIONS, KeywordSuggestions::input($version, Profile::current()),
                KeywordSuggestions::schema(), AiTask::of(AiAction::Keywords));
        } catch (AiPaused) {
            $version->touch(); // no keywords yet; AiUse::resume() asks again for what was held since the pause

            return;
        }
        if (is_array($result['data'])) {
            KeywordSuggestions::save($version, $result['data']);
        } else {
            $version->update(['read_error' => __('Claude gave no usable answer. Try again.')]);
        }
    }

    public function failed(?Throwable $e): void
    {
        CvVersion::find($this->cvVersionId)?->update(['read_error' => ClaudeError::explain($e)]);
    }
}
