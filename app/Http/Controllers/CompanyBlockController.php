<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CompanyBlockController extends Controller
{
    /** Never process this company's jobs again. */
    public function store(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $done = $company->block(is_string($data['note'] ?? null) ? $data['note'] : null);

        $message = __(':name blocked.', ['name' => $company->name]);
        if ($done['skipped'] > 0) {
            $message .= ' '.trans_choice(':n job in the Inbox skipped.|:n jobs in the Inbox skipped.', $done['skipped'],
                ['n' => $done['skipped']]);
        }
        if ($done['boards'] > 0) {
            $message .= ' '.__('Its company board is turned off.');
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    public function destroy(Company $company): RedirectResponse
    {
        $company->unblock();
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name unblocked: its new jobs come in again.',
            ['name' => $company->name])]);

        return back();
    }
}
