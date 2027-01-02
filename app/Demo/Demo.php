<?php

declare(strict_types=1);

namespace App\Demo;

/**
 * The public demo (DEMO_MODE): made-up data that anyone may click through. What it turns off, in one place: the
 * routes below (App\Http\Middleware\DemoMode refuses them with a toast), outbound HTTP (AppServiceProvider), and the
 * scheduled work that fetches (routes/console.php). The AI answers by rules: DemoGateway.
 */
final class Demo
{
    /** Why each refused route is off, by what it would do. */
    public const REFUSED = [
        'would fetch from the internet' => [
            'gmail.connect', 'gmail.callback', 'mail.check', 'sources.run', 'sources.run-all',
            'sources.companies.store', 'ai-spend-settings.check-prices', 'claude-settings.check-waiting',
        ],
        'would change a key or mail settings' => [
            'claude-settings.update', 'email-settings.update', 'sources.himalayas-key.update',
            'sources.himalayas-key.destroy',
        ],
        'would change the demo account' => [
            'logout', 'profile.update', 'profile.destroy', 'profile.email', 'profile.email-code',
            'user-password.update', 'verification.send', 'two-factor.enable', 'two-factor.disable',
            'two-factor.confirm',
            'two-factor.regenerate-recovery-codes', 'passkey.store', 'passkey.destroy',
        ],
    ];

    public static function on(): bool
    {
        return config('app.demo') === true;
    }

    /** Why the demo refuses this route, or null when it allows it. */
    public static function refuses(?string $route, bool $addsByLinkOnly = false): ?string
    {
        if ($route === 'jobs.store' && $addsByLinkOnly) {
            return 'would fetch the page from the internet: paste the job description instead';
        }

        return array_find_key(self::REFUSED, fn (array $routes): bool => in_array($route, $routes, true));
    }
}
