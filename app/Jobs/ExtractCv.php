<?php

namespace App\Jobs;

use App\Ai\LlmGateway;
use App\Cv\CvExtraction;
use App\Models\AppSetting;
use App\Models\CvVersion;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** API mode: asks the active AI provider to read one CV version. In agent CLI mode the MCP tools do this instead. */
class ExtractCv implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public int $cvVersionId) {}

    /** Queue it when the API can be used; otherwise the agent CLI reads the CV at the next check. */
    public static function queueIfApi(CvVersion $version): void
    {
        if (AppSetting::current()->apiReady()) {
            self::dispatch($version->id);
        }
    }

    public function handle(LlmGateway $gateway): void
    {
        $version = CvVersion::find($this->cvVersionId);
        $settings = AppSetting::current();
        if (! $version || ! ($settings->activeProvider?->isConfigured() ?? false)) {
            return;
        }

        $result = $gateway->structured(
            $settings->effectiveDefaultModel(),
            'low',
            CvExtraction::INSTRUCTIONS,
            $version->text,
            CvExtraction::schema(),
        );

        if ($result['status'] === 'ok' && is_array($result['data'])) {
            CvExtraction::save($version, $result['data']);
            SuggestKeywords::dispatch($version->id);
        }
    }
}
