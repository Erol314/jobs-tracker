<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Clippy\PageCoder;
use App\Http\Controllers\Controller;
use App\Models\PageChange;
use App\Models\User;
use App\Support\Themes;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Support\Facades\Vite;
use Inertia\Inertia;
use Inertia\Response;

/** Themes, Clippy, and what Clippy changed on the pages. Those changes never apply here, so all can be undone. */
class AppearanceController extends Controller
{
    public function edit(#[CurrentUser] User $user): Response
    {
        $stylesheets = [];
        foreach (array_keys(Themes::all()) as $id) {
            $stylesheets[$id] = Vite::asset((string) Themes::stylesheet($id));
        }

        return Inertia::render('settings/Appearance', [
            // Where each theme's stylesheet is, so that a picked theme shows at once. Only this page needs them.
            'stylesheets' => $stylesheets,
            'changes' => fn () => PageChange::where('user_id', $user->id)->where('once', false)->latest('id')
                ->get()->map(PageCoder::row(...)),
        ]);
    }
}
