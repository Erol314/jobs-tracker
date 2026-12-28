<?php

namespace App\Jobs;

use App\Ai\LlmGateway;
use App\Cv\KeywordSuggestions;
use App\Models\AppSetting;
use App\Models\CvVersion;
use App\Models\Profile;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** API mode: asks the active AI provider for search keywords from one CV version's details. */
class SuggestKeywords implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public int $cvVersionId) {}

    public static function apiAvailable(): bool
    {
        return AppSetting::current()->apiReady();
    }

    public function handle(LlmGateway $gateway): void
    {
        $version = CvVersion::find($this->cvVersionId);
        $settings = AppSetting::current();
        if (! $version || $version->details === null || ! ($settings->activeProvider?->isConfigured() ?? false)) {
            return;
        }
        $result = $gateway->structured(
            $settings->effectiveDefaultModel(),
            'low',
            KeywordSuggestions::INSTRUCTIONS,
            KeywordSuggestions::input($version, Profile::current()),
            KeywordSuggestions::schema(),
        );
        if ($result['status'] === 'ok' && is_array($result['data'])) {
            KeywordSuggestions::save($version, $result['data']);
        }
    }
}
