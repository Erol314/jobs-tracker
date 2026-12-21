<?php

namespace App\Jobs;

use App\Assessment\ClaudeGateway;
use App\Cv\SkillExtraction;
use App\Enums\AssessmentMode;
use App\Models\AppSetting;
use App\Models\CvVersion;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** API mode: asks Claude for the skills of one CV version. In Claude Code mode the MCP tools do this instead. */
class ExtractCvSkills implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public int $cvVersionId) {}

    /** Queue it when the API can be used; otherwise Claude Code picks the CV up (it has no skills yet). */
    public static function queueIfApi(CvVersion $version): void
    {
        $settings = AppSetting::current();
        if ($settings->assessment_mode === AssessmentMode::Api && filled($settings->claude_api_key)) {
            self::dispatch($version->id);
        }
    }

    public function handle(ClaudeGateway $gateway): void
    {
        $version = CvVersion::find($this->cvVersionId);
        $settings = AppSetting::current();
        if (! $version || blank($settings->claude_api_key)) {
            return;
        }

        $result = $gateway->structured($settings->claude_api_key, $settings->default_model, 'low',
            SkillExtraction::INSTRUCTIONS, $version->text, SkillExtraction::schema());

        if (is_array($result['data']['skills'] ?? null)) {
            $version->update(['skills' => SkillExtraction::clean($result['data']['skills'])]);
        }
    }
}
