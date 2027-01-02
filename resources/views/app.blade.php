<!DOCTYPE html>
<html
    lang="{{ str_replace('_', '-', app()->getLocale()) }}"
    data-theme="{{ $theme ?? 'default' }}"
    @if ($wallpaperStyle ?? '') style="{{ $wallpaperStyle }}" @endif
    @class(['dark' => ($themeMode ?? null) ? $themeMode === 'dark' : ($appearance ?? 'system') === 'dark'])
>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        {{-- Served under a path (the demo in the browser, demo-wasm/): the frontend adds it to its URLs --}}
        @if (request()->getBaseUrl() !== '')
            <script>window.__APP_BASE__ = @json(request()->getBaseUrl());</script>
        @endif

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                {{-- A theme with one look keeps it, see app/Support/Themes.php --}}
                if (appearance === 'system' && @json(($themeMode ?? null) === null)) {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(0.965 0.007 80.7);
            }

            html.dark {
                background-color: oklch(0.21 0.012 215);
            }
        </style>

        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
        <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

        @if (request()->getBaseUrl() === '')
            @fonts
        @else
            {{-- Built with relative URLs (demo-wasm/): the font files are relative to their CSS, inlined here --}}
            @php($fonts = (string) app(\Illuminate\Foundation\Vite::class)->fonts())
            {!! str_replace('url("./', 'url("'.asset('build/assets').'/', $fonts) !!}
        @endif

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        {{-- The picked theme's own stylesheet, only for those who use it; see resources/js/themes/README.md --}}
        @if ($themeStylesheet ?? null)
            <link rel="stylesheet" href="{{ Vite::asset($themeStylesheet) }}" data-theme-css>
        @endif
        <x-inertia::head>
            <title>{{ config('app.name', 'Jobs Tracker') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
