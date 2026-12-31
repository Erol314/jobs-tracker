<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Themes;
use App\Support\Wallpapers;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleAppearance
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $theme = Themes::pick($request->cookie('theme'));

        View::share('appearance', $request->cookie('appearance') ?? 'system');
        View::share('theme', $theme);
        View::share('themeHasDark', Themes::hasDark($theme));
        View::share('themeStylesheet', Themes::stylesheet($theme));
        // A theme that shows a wallpaper gets the picked one on <html> at once, so the first paint already has it.
        View::share('wallpaperStyle', Themes::showsWallpaper($theme)
            ? Wallpapers::style(Wallpapers::urls(
                Wallpapers::pick($request->cookie('wallpaper'), $request->user()?->id),
                $request->user()?->id,
            ))
            : '');

        return $next($request);
    }
}
