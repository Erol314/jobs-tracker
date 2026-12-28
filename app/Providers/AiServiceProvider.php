<?php

namespace App\Providers;

use App\Ai\AgentCli;
use App\Ai\GatewayFactory;
use App\Ai\LlmGateway;
use App\Assessment\ClaudeCodeCli;
use Illuminate\Support\ServiceProvider;

class AiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(LlmGateway::class, fn ($app) => $app->make(GatewayFactory::class)->forActive());
        $this->app->bind(AgentCli::class, ClaudeCodeCli::class);
    }
}
