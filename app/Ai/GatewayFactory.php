<?php

namespace App\Ai;

use App\Ai\Providers\AnthropicGateway;
use App\Ai\Providers\AntigravityCliGateway;
use App\Ai\Providers\OpenAiCompatibleGateway;
use App\Enums\AiProviderType;
use App\Models\AiProvider;
use App\Models\AppSetting;

/** Builds an LlmGateway instance for any saved provider or the active one. */
class GatewayFactory
{
    public function for(AiProvider $provider): LlmGateway
    {
        return match ($provider->type) {
            AiProviderType::Anthropic => new AnthropicGateway((string) $provider->api_key),
            AiProviderType::OpenAiCompatible => new OpenAiCompatibleGateway(
                (string) $provider->base_url,
                $provider->api_key,
            ),
            AiProviderType::AntigravityCli => new AntigravityCliGateway,
        };
    }

    /**
     * Build the gateway for the currently active AI provider.
     *
     * @throws LlmException when no provider is configured
     */
    public function forActive(): LlmGateway
    {
        $provider = AppSetting::current()->activeProvider;
        if (! $provider) {
            throw new LlmException('Configure an AI provider in Settings → AI.');
        }

        return $this->for($provider);
    }
}
