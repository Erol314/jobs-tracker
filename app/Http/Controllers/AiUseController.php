<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Assessment\AiUse;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** The owner's pause button for everything that spends Claude tokens. */
class AiUseController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $request->validate(['paused' => ['required', 'boolean']]);
        if ($request->boolean('paused')) {
            AiUse::pause();
            $message = Text::t('AI use paused. New work is kept and waits; no Claude tokens are spent.');
        } else {
            $n = AiUse::resume();
            $message = $n === 0
                ? Text::t('AI use is on again.')
                : Text::t('AI use is on again: :n held :tasks started.', [
                    'n' => $n, 'tasks' => Str::plural('task', $n),
                ]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
