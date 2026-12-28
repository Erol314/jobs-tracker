<?php

namespace App\Models;

use App\Enums\AiProviderType;
use App\Enums\AssessmentMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The install's single settings row. */
class AppSetting extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'google_client_secret' => 'encrypted',
            'himalayas_api_key' => 'encrypted',
            'max_assessments_per_day' => 'integer',
            'assessment_mode' => AssessmentMode::class,
            'auto_check_new_jobs' => 'boolean',
            'claude_code_batch_size' => 'integer',
            'agent_cli_paths' => 'array',
            'stage_rules' => 'array',
        ];
    }

    /** @return BelongsTo<AiProvider, $this> */
    public function activeProvider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'active_provider_id');
    }

    public static function current(): self
    {
        $settings = self::first();
        if ($settings === null) {
            $provider = AiProvider::create([
                'name' => 'Anthropic',
                'type' => AiProviderType::Anthropic,
                'base_url' => null,
                'default_model' => 'claude-haiku-5-5',
                'recheck_model' => 'claude-opus-5-5',
            ]);
            $settings = self::create(['active_provider_id' => $provider->id])->refresh();
        }

        return $settings;
    }

    public function apiReady(): bool
    {
        return $this->assessment_mode === AssessmentMode::Api
            && ($this->activeProvider?->isConfigured() ?? false);
    }

    public function effectiveDefaultModel(): string
    {
        if ($this->assessment_mode === AssessmentMode::Api && $this->activeProvider !== null) {
            return $this->activeProvider->default_model;
        }

        return $this->default_model;
    }

    public function effectiveRecheckModel(): string
    {
        if ($this->assessment_mode === AssessmentMode::Api && $this->activeProvider !== null) {
            return $this->activeProvider->effectiveRecheckModel();
        }

        return $this->recheck_model;
    }

    public function agentCliPath(string $runner = 'claude_code'): ?string
    {
        $path = $this->agent_cli_paths[$runner] ?? null;

        return is_string($path) && filled($path) ? $path : null;
    }

    public function setAgentCliPath(string $runner, ?string $path): void
    {
        $paths = $this->agent_cli_paths ?? [];
        if (filled($path)) {
            $paths[$runner] = $path;
        } else {
            unset($paths[$runner]);
        }
        $this->agent_cli_paths = $paths === [] ? null : $paths;
    }
}
