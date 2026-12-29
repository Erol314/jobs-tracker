<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Assessment\Rechecks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** Checks many jobs again in one go, once the owner has seen how many. */
class BoardRecheckController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['scope' => ['required', 'in:outdated,all']]);
        $scope = $request->string('scope')->value();
        $n = Rechecks::start($scope === 'outdated');
        Inertia::flash('toast', $n === 0
            ? [
                'type' => 'info',
                'message' => __('Every job in the Inbox and To apply is already checked with your current CV.'),
            ]
            : [
                'type' => 'success',
                'message' => __('Checking :n :jobs again.', ['n' => $n, 'jobs' => Str::plural('job', $n)]),
            ]);

        return back();
    }
}
