<?php

namespace App\Enums;

enum AiProviderType: string
{
    case Anthropic = 'anthropic';
    case OpenAiCompatible = 'openai_compatible';
    case AntigravityCli = 'antigravity_cli';

    public function label(): string
    {
        return match ($this) {
            self::Anthropic => 'Anthropic',
            self::OpenAiCompatible => 'OpenAI-compatible',
            self::AntigravityCli => 'Antigravity CLI',
        };
    }
}
