<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Clippy\PageCoder;
use App\Models\PageChange;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The owner's switches for what Clippy changed on the pages, and files to share such a change with someone else. */
class PageChangeController extends Controller
{
    /** Read again by resources/js/lib/changeFile.ts. */
    private const FORMAT = ['format' => 'jobs-tracker-script', 'version' => 1];

    /** A change as a file, without anything about its owner besides what is in the code. */
    public function export(#[CurrentUser] User $user, int $change): JsonResponse
    {
        $change = $this->mine($user, $change);
        $name = str($change->title)->slug()->limit(60, '')->value() ?: 'script';

        return response()->json(
            [...self::FORMAT, ...$change->only(['title', 'component', 'overlay', 'css', 'js'])],
            headers: ['Content-Disposition' => "attachment; filename=\"{$name}.clippy.json\""],
            options: JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    /** Adds a change from such a file. Someone else wrote it, so it stays off until the owner switches it on. */
    public function store(Request $request, #[CurrentUser] User $user): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'component' => ['present', 'nullable', 'string', 'max:100', function ($field, $page, $fail) {
                if (! PageCoder::isPage($page)) {
                    $fail('This script is for a page your version of the app does not have.');
                }
            }],
            'overlay' => ['required', 'boolean'],
            'css' => ['nullable', 'string', 'max:'.PageCoder::MAX_CODE, 'required_without:js'],
            'js' => ['nullable', 'string', 'max:'.PageCoder::MAX_CODE],
        ]);
        PageChange::create([
            'user_id' => $user->id,
            'title' => str($data['title'])->squish()->limit(80)->value(),
            'component' => $data['component'],
            'overlay' => $data['component'] === null && $data['overlay'],
            'css' => $data['css'] ?? null,
            'js' => $data['js'] ?? null,
            'once' => false,
            'enabled' => false,
        ]);

        return $this->done($request);
    }

    public function update(Request $request, #[CurrentUser] User $user, int $change): JsonResponse|RedirectResponse
    {
        $this->mine($user, $change)->update($request->validate(['enabled' => ['required', 'boolean']]));

        return $this->done($request);
    }

    /** Every change off at once: the way out when a page no longer works. */
    public function allOff(Request $request, #[CurrentUser] User $user): JsonResponse|RedirectResponse
    {
        PageChange::where('user_id', $user->id)->update(['enabled' => false]);

        return $this->done($request);
    }

    public function destroy(Request $request, #[CurrentUser] User $user, int $change): JsonResponse|RedirectResponse
    {
        $this->mine($user, $change)->delete();

        return $this->done($request);
    }

    /** A one-off script asks here before it runs, so it runs a single time in however many windows the chat is open. */
    public function run(Request $request, #[CurrentUser] User $user, int $change): JsonResponse
    {
        $script = $this->mine($user, $change);
        $first = PageChange::whereKey($script->id)->where('once', true)->whereNull('ran_at')
            ->update(['ran_at' => now()]) === 1;

        return response()->json(['run' => $script->once && ($first || $request->boolean('again'))]);
    }

    private function mine(User $user, int $change): PageChange
    {
        return PageChange::where('user_id', $user->id)->findOrFail($change);
    }

    private function done(Request $request): JsonResponse|RedirectResponse
    {
        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }
}
