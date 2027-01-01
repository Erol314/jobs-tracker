<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\Themes;
use App\Support\UploadError;
use App\Support\Wallpapers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Inertia\Inertia;
use Inertia\Response;

class AppearanceController extends Controller
{
    public function edit(Request $request): Response
    {
        $stylesheets = [];
        foreach (array_keys(Themes::all()) as $id) {
            $stylesheets[$id] = Vite::asset((string) Themes::stylesheet($id));
        }

        $wallpapers = [];
        foreach (Wallpapers::presets() as $id => $label) {
            $wallpapers[] = ['id' => $id, 'label' => $label, ...(array) Wallpapers::urls($id)];
        }

        // Where each theme's stylesheet and each wallpaper is, so that a pick shows at once. Only this page needs them.
        return Inertia::render('settings/Appearance', [
            'stylesheets' => $stylesheets,
            'wallpapers' => $wallpapers,
            'wallpaper' => Wallpapers::pick($request->cookie('wallpaper'), $request->user()?->id),
            'upload' => Wallpapers::urls(Wallpapers::UPLOAD, $request->user()?->id),
            'oldUpload' => $request->user() !== null && Wallpapers::hasOldUpload($request->user()->id),
            'maxFileBytes' => WallpaperController::MAX_BYTES,
            'serverMaxBytes' => UploadError::serverLimitBytes(),
        ]);
    }
}
