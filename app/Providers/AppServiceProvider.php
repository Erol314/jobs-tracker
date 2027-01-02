<?php

declare(strict_types=1);

namespace App\Providers;

use App\Ai\AgentCli;
use App\Ai\LlmGateway;
use App\Ai\MeteredGateway;
use App\Ai\Providers\AnthropicGateway;
use App\Assessment\ClaudeCodeCli;
use App\Demo\Demo;
use App\Demo\DemoGateway;
use App\Models\AppSetting;
use App\Support\LooseJson;
use App\Support\PendingMigrations;
use Carbon\CarbonImmutable;
use CuyZ\Valinor\Cache\FileSystemCache;
use CuyZ\Valinor\Cache\FileWatchingCache;
use CuyZ\Valinor\Mapper\TreeMapper;
use CuyZ\Valinor\MapperBuilder;
use Illuminate\Foundation\DevCommands;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    #[\Override]
    public function register(): void
    {
        // Checks untrusted JSON (job boards) against typed classes; see App\Support\LooseJson.
        $this->app->singleton(TreeMapper::class, function (): TreeMapper {
            $builder = (new MapperBuilder)
                ->allowSuperfluousKeys()
                // absolute_url fills $absoluteUrl
                ->registerKeyConverter(LooseJson::camel(...));
            if (! $this->app->runningUnitTests()) {
                // Remembers each class's shape between requests, and notices when a class file changes.
                $builder = $builder->withCache(
                    new FileWatchingCache(new FileSystemCache(storage_path('framework/cache/valinor'))),
                );
            }

            return $builder->mapper();
        });

        // Built per use, not once: a queue worker runs for hours, and the owner may change the key meanwhile.
        $this->app->bind(AnthropicGateway::class,
            fn (): AnthropicGateway => new AnthropicGateway((string) AppSetting::current()->claude_api_key));
        $this->app->bind(LlmGateway::class, fn (): LlmGateway => new MeteredGateway(
            Demo::on() ? new DemoGateway : $this->app->make(AnthropicGateway::class)));
        $this->app->bind(AgentCli::class, ClaudeCodeCli::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        PendingMigrations::guard();

        // The public demo reaches nothing outside: a call that would is an error, not a fetch (App\Demo\Demo).
        if (Demo::on()) {
            Http::preventStrayRequests();
            // Nothing to protect: made-up data, and in the browser build the "server" is the visitor's own tab, whose
            // frame cannot read the XSRF cookie (demo-wasm/)
            PreventRequestForgery::except(['*']);
        }

        // `composer dev` also runs the scheduler, which fetches the job boards every 6 hours.
        DevCommands::artisan('schedule:work', 'scheduler');
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
