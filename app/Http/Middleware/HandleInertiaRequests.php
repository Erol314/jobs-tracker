<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Activity\BackgroundActivity;
use App\Demo\Demo;
use App\Models\MailMessage;
use App\Usage\AiSpend;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    #[\Override]
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    #[\Override]
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    #[\Override]
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'demo' => Demo::on(),
            'auth' => [
                'user' => $request->user(),
            ],
            'repliesNeedingYou' => fn () => $request->user() === null ? 0 : MailMessage::needingOwner()->count(),
            'ai' => fn () => $request->user() === null ? null : AiSpend::meter(),
            // Also on partial reloads: it decides whether the page keeps asking what runs in the background.
            'activity' => Inertia::always(fn () => $request->user() === null ? null : BackgroundActivity::current()),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
