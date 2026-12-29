<?php

namespace App\Http\Controllers;

use App\Discovery\AtsCompanies;
use App\Discovery\Boards;
use App\Discovery\Boards\CompanyBoard;
use App\Discovery\Boards\Himalayas;
use App\Discovery\Discovery;
use App\Models\AppSetting;
use App\Models\JobBoard;
use App\Models\Profile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SourceController extends Controller
{
    public function index(): Response
    {
        $counts = DB::table('job_postings')->select('source', DB::raw('count(*) as total'),
            DB::raw('sum(case when skip_reason is null then 1 else 0 end) as kept'))
            ->groupBy('source')->get()->keyBy('source');
        $count = function (string $key, string $col) use ($counts): int {
            $n = $counts[$key]->{$col} ?? 0;

            return is_numeric($n) ? (int) $n : 0;
        };

        $boards = collect(Boards::all())->map(function ($board, string $key) use ($count) {
            $state = JobBoard::for($key);

            return [
                'key' => $key,
                'name' => $board->name(),
                'homepage' => $board->homepage(),
                'enabled' => $state->enabled,
                'last_run_at' => $state->last_run_at,
                'last_found' => $state->last_found,
                'last_matched' => $state->last_matched,
                'last_added' => $state->last_added,
                'last_pages' => $state->last_pages, // null for boards read in one request
                'last_error' => $state->last_error,
                'status' => $state->isActive() ? $state->status : JobBoard::IDLE,
                'progress' => $state->isActive() ? $state->progress : null,
                // Queued for a while and never started: the queue worker is probably not running.
                'worker_missing' => $state->isActive() && $state->status === JobBoard::QUEUED
                    && $state->status_changed_at?->lt(now()->subSeconds(20)) === true,
                // Only Himalayas takes an optional key; null for boards without one.
                'api_key' => $key === 'himalayas' ? filled(AppSetting::current()->himalayas_api_key) : null,
                'companies' => $board instanceof CompanyBoard ? self::companies($key) : null,
                'jobs' => $count($key, 'total'),
                'kept' => $count($key, 'kept'),
            ];
        })->values();

        return Inertia::render('Sources/Index', [
            'boards' => $boards,
            'manual' => ['jobs' => $count('manual', 'total'), 'kept' => $count('manual', 'kept')],
            'keywords' => Profile::current()->must_have_keywords ?? [],
            'maxNew' => Discovery::MAX_NEW,
        ]);
    }

    /** @return array{total: int, enabled: int, user: int} */
    private static function companies(string $key): array
    {
        AtsCompanies::ensureLoaded($key);

        return AtsCompanies::counts($key);
    }

    public function update(Request $request, string $board): RedirectResponse
    {
        Boards::get($board);
        $request->validate(['enabled' => ['required', 'boolean']]);
        JobBoard::for($board)->update(['enabled' => $request->boolean('enabled')]);

        return back();
    }

    /** Saves the owner's free Himalayas API key, once Himalayas has accepted it. */
    public function saveHimalayasKey(Request $request): RedirectResponse
    {
        $request->validate(['api_key' => ['required', 'string', 'max:255']]);
        $key = $request->string('api_key')->trim()->value();
        $accepted = Himalayas::acceptsKey($key);
        if ($accepted === false) {
            throw ValidationException::withMessages([
                'api_key' => __('Himalayas did not accept this key. Copy the whole key from your API keys page.'),
            ]);
        }
        if ($accepted === null) {
            throw ValidationException::withMessages([
                'api_key' => __('Himalayas could not be reached to check the key. Try again in a minute.'),
            ]);
        }
        AppSetting::current()->update(['himalayas_api_key' => $key]);

        return back();
    }

    public function removeHimalayasKey(): RedirectResponse
    {
        AppSetting::current()->update(['himalayas_api_key' => null]);

        return back();
    }

    /** Fetches from every board that is on and not at work already, in one request. */
    public function runAll(): RedirectResponse
    {
        foreach (array_keys(Boards::all()) as $key) {
            $state = JobBoard::for($key);
            if ($state->enabled && ! $state->isActive()) {
                $state->queueFetch();
            }
        }

        return back();
    }

    public function run(string $board): RedirectResponse
    {
        Boards::get($board);
        JobBoard::for($board)->queueFetch();

        return back();
    }
}
