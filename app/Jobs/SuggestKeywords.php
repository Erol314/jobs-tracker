<?php

declare(strict_types=1);

namespace App\Jobs;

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

/** API mode: asks Claude for search keywords from one CV version's details. In Claude Code mode the MCP tools do this. */
class SuggestKeywords implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public int $cvVersionId) {}

    public static function apiAvailable(): bool
    {
        $settings = AppSetting::current();

        return $settings->assessment_mode === AssessmentMode::Api && filled($settings->claude_api_key);
    }

    public function handle(ClaudeGateway $gateway): void
    {
        $version = CvVersion::find($this->cvVersionId);
        $settings = AppSetting::current();
        if ($version === null || $version->details === null || blank($settings->claude_api_key)) {
            return;
        }
        $result = $gateway->structured($settings->claude_api_key, $settings->default_model, 'low',
            KeywordSuggestions::INSTRUCTIONS, KeywordSuggestions::input($version, Profile::current()),
            KeywordSuggestions::schema(), AiTask::of(AiAction::Keywords));
        if (is_array($result['data'])) {
            KeywordSuggestions::save($version, $result['data']);
        }
    }
}
