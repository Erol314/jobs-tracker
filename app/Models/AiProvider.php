<?php

namespace App\Models;

use App\Ai\Providers\AntigravityCliGateway;
use App\Enums\AiProviderType;
use Illuminate\Database\Eloquent\Model;

/** A configured AI API provider (Anthropic or any OpenAI-compatible endpoint). */
class AiProvider extends Model
{
    /** Quick-fill presets shown on the Settings → AI page. */
    public const PRESETS = [
        'anthropic' => [
            'name' => 'Anthropic',
            'type' => 'anthropic',
            'base_url' => null,
            'default_model' => 'claude-haiku-5-5',
            'recheck_model' => 'claude-opus-5-5',
        ],
        'openai' => [
            'name' => 'OpenAI',
            'type' => 'openai_compatible',
            'base_url' => 'https://api.openai.com/v1',
            'default_model' => 'gpt-4.1-mini',
            'recheck_model' => 'gpt-4.1',
        ],
        'gemini' => [
            'name' => 'Gemini',
            'type' => 'openai_compatible',
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
            'default_model' => 'gemini-2.5-flash',
            'recheck_model' => 'gemini-2.5-pro',
        ],
        'openrouter' => [
            'name' => 'OpenRouter',
            'type' => 'openai_compatible',
            'base_url' => 'https://openrouter.ai/api/v1',
            'default_model' => 'anthropic/claude-haiku-4.5',
            'recheck_model' => 'anthropic/claude-sonnet-4.5',
        ],
        'ollama' => [
            'name' => 'Ollama (local)',
            'type' => 'openai_compatible',
            'base_url' => 'http://localhost:11434/v1',
            'default_model' => 'llama3.2',
            'recheck_model' => null,
        ],
        'antigravity' => [
            'name' => 'Antigravity (agy)',
            'type' => 'antigravity_cli',
            'base_url' => null,
            'default_model' => 'gemini-helium-low',
            'recheck_model' => 'gemini-4-neon-medium',
        ],
    ];

    protected $guarded = ['id'];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return [
            'type' => AiProviderType::class,
            'api_key' => 'encrypted',
        ];
    }

    public function isLocalBaseUrl(): bool
    {
        if (blank($this->base_url)) {
            return false;
        }

        $host = strtolower((string) parse_url($this->base_url, PHP_URL_HOST));

        return in_array($host, ['localhost', '127.0.0.1', '::1', 'host.docker.internal'], true)
            || str_ends_with($host, '.local');
    }

    public function isConfigured(): bool
    {
        return match ($this->type) {
            AiProviderType::Anthropic => filled($this->api_key),
            AiProviderType::OpenAiCompatible => filled($this->base_url)
                && (filled($this->api_key) || $this->isLocalBaseUrl()),
            AiProviderType::AntigravityCli => AntigravityCliGateway::resolveBinary() !== null,
        };
    }

    public function effectiveRecheckModel(): string
    {
        return filled($this->recheck_model) ? $this->recheck_model : $this->default_model;
    }
}
