<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Assessment\AiUse;
use App\Support\Text;
use App\Usage\AiBudget;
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
            Inertia::flash('toast', ['type' => 'success',
                'message' => Text::t('AI use paused. New work is kept and waits; no Claude tokens are spent.')]);

            return back();
        }
        $blocked = AiBudget::blocksResume(); // it would pause again at the next call
        if ($blocked !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $blocked]);

            return back();
        }
        $n = AiUse::resume();
        Inertia::flash('toast', ['type' => 'success', 'message' => $n === 0
            ? Text::t('AI use is on again.')
            : Text::t('AI use is on again: :n held :tasks started.', ['n' => $n, 'tasks' => Str::plural('task', $n)])]);

        return back();
    }
}
