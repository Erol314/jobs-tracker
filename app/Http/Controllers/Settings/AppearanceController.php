<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\Themes;
use Illuminate\Support\Facades\Vite;
use Inertia\Inertia;
use Inertia\Response;

class AppearanceController extends Controller
{
    public function edit(): Response
    {
        $stylesheets = [];
        foreach (array_keys(Themes::all()) as $id) {
            $stylesheets[$id] = Vite::asset((string) Themes::stylesheet($id));
        }

        // Where each theme's stylesheet is, so that a picked theme shows at once. Only this page needs them.
        return Inertia::render('settings/Appearance', ['stylesheets' => $stylesheets]);
    }
}
