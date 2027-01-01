<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * The pictures a see-through theme can show behind the app (Settings → Appearance → Background). A preset is a folder
 * in public/wallpapers with a wallpaper.json (its name), a sharp light.svg and dark.svg, and blurred copies of both
 * (frost-light.svg, frost-dark.svg) for panels that look frosted, drawn by scripts/wallpapers/build.mjs. The owner may
 * also upload a picture of their own (WallpaperImage): one sharp file for both looks and one blurred. The choice is a
 * cookie, like the theme.
 */
final class Wallpapers
{
    /** The theme's own background (its --theme-wallpaper), no picture. */
    public const string NONE = 'none';

    /** The owner's own picture. */
    public const string UPLOAD = 'upload';

    /**
     * The presets, by id, with their names, in folder order: the first one is the default.
     *
     * @return array<string, string>
     */
    public static function presets(): array
    {
        return once(function (): array {
            $presets = [];
            $files = glob(public_path('wallpapers/*/wallpaper.json'));
            foreach ($files === false ? [] : $files as $file) {
                $text = file_get_contents($file);
                $json = $text === false ? null : json_decode($text, true);
                $id = basename(dirname($file));
                $presets[$id] = is_array($json) && is_string($json['label'] ?? null) ? $json['label'] : $id;
            }

            return $presets;
        });
    }

    /**
     * The choice to use for what the browser sent: a preset id, NONE, or UPLOAD when the owner has uploaded a picture;
     * anything else means the default preset.
     */
    public static function pick(mixed $choice, ?int $userId = null): string
    {
        if ($choice === self::NONE || (is_string($choice) && array_key_exists($choice, self::presets()))) {
            return $choice;
        }
        if ($choice === self::UPLOAD && $userId !== null && self::hasUpload($userId)) {
            return $choice;
        }

        return array_key_first(self::presets()) ?? self::NONE;
    }

    /**
     * Where the chosen wallpaper's files are, or null for NONE: the sharp picture and its blurred copy, for each look.
     * The file's hash is in the URL, so the browser may keep it for good and still sees a new one.
     *
     * @return array{light: string, dark: string, frostLight: string, frostDark: string}|null
     */
    public static function urls(string $choice, ?int $userId = null): ?array
    {
        if ($choice === self::UPLOAD) {
            return $userId !== null && self::hasUpload($userId) ? self::uploadUrls($userId) : null;
        }
        if (! array_key_exists($choice, self::presets())) {
            return null;
        }

        return [
            'light' => self::presetUrl($choice, 'light'),
            'dark' => self::presetUrl($choice, 'dark'),
            'frostLight' => self::presetUrl($choice, 'frost-light'),
            'frostDark' => self::presetUrl($choice, 'frost-dark'),
        ];
    }

    /** Where a file of the owner's uploaded picture ('sharp' or 'frost') is kept, on the local disk (not public). */
    public static function uploadPath(int $userId, string $file): string
    {
        return "wallpapers/{$userId}/{$file}.webp";
    }

    public static function hasUpload(int $userId): bool
    {
        $disk = Storage::disk('local');

        return $disk->exists(self::uploadPath($userId, 'sharp')) && $disk->exists(self::uploadPath($userId, 'frost'));
    }

    /**
     * Whether the owner uploaded a picture before sharp ones were kept: only its pale blurred copies (light.webp,
     * dark.webp) are left, and the original never was, so Settings asks for it again.
     */
    public static function hasOldUpload(int $userId): bool
    {
        return ! self::hasUpload($userId) && Storage::disk('local')->exists(self::uploadPath($userId, 'light'));
    }

    /**
     * Where the uploaded picture's files are served, with each file's hash. The same picture in both looks.
     *
     * @return array{light: string, dark: string, frostLight: string, frostDark: string}
     */
    private static function uploadUrls(int $userId): array
    {
        $url = fn (string $file): string => route('appearance.wallpaper.show', [
            'file' => $file,
            'v' => substr(hash('xxh3', (string) Storage::disk('local')->get(self::uploadPath($userId, $file))), 0, 12),
        ]);
        [$sharp, $frost] = [$url('sharp'), $url('frost')];

        return ['light' => $sharp, 'dark' => $sharp, 'frostLight' => $frost, 'frostDark' => $frost];
    }

    /**
     * The CSS for <html>'s style attribute that puts a wallpaper on the page, or '' for none. The URLs need no quotes:
     * they have no spaces or brackets.
     *
     * @param  array{light: string, dark: string, frostLight: string, frostDark: string}|null  $urls
     */
    public static function style(?array $urls): string
    {
        return $urls === null
            ? ''
            : "--app-wallpaper-light: url({$urls['light']}) center / cover; "
                ."--app-wallpaper-dark: url({$urls['dark']}) center / cover; "
                ."--app-wallpaper-frost-light: url({$urls['frostLight']}) center / cover; "
                ."--app-wallpaper-frost-dark: url({$urls['frostDark']}) center / cover;";
    }

    private static function presetUrl(string $id, string $name): string
    {
        $path = public_path("wallpapers/{$id}/{$name}.svg");
        $hash = is_file($path) ? substr((string) hash_file('xxh3', $path), 0, 12) : '';

        return asset("wallpapers/{$id}/{$name}.svg").'?v='.$hash;
    }
}
