<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The looks the owner can pick besides the default one. Each is a folder in resources/js/themes with a theme.json
 * (its name and its looks: light, dark or both) and a theme.css, so adding a theme means adding a folder: nothing here
 * names one. Only the stylesheet of the theme in use is sent to the browser.
 */
final class Themes
{
    public const string DEFAULT = 'default';

    /**
     * The themes found, by id, with the looks each one has: ['light'] or ['dark'] for a theme with only one.
     *
     * @return array<string, list<string>>
     */
    public static function all(): array
    {
        return array_map(
            fn (array $manifest): array => is_array($manifest['modes'] ?? null)
                ? array_values(array_filter($manifest['modes'], is_string(...)))
                : ['light', 'dark'],
            self::manifests(),
        );
    }

    /** Whether the theme shows a wallpaper (theme.json "wallpaper": true): Settings then offers a Background picker. */
    public static function showsWallpaper(string $id): bool
    {
        return (self::manifests()[$id]['wallpaper'] ?? false) === true;
    }

    /**
     * Each theme's theme.json, by id.
     *
     * @return array<string, array<mixed>>
     */
    private static function manifests(): array
    {
        return once(function (): array {
            $manifests = [];
            $files = glob(resource_path('js/themes/*/theme.json'));
            foreach ($files === false ? [] : $files as $file) {
                $text = file_get_contents($file);
                $json = $text === false ? null : json_decode($text, true);
                $manifests[basename(dirname($file))] = is_array($json) ? $json : [];
            }

            return $manifests;
        });
    }

    /** The theme to use for what the browser sent: an id that is no folder (any more) means the default one. */
    public static function pick(mixed $id): string
    {
        return is_string($id) && preg_match('/^[a-z0-9-]+$/', $id) === 1 && array_key_exists($id, self::all())
            ? $id
            : self::DEFAULT;
    }

    /** The one look of a theme that has only one ('light' or 'dark'), which then holds whatever the owner picks. */
    public static function onlyMode(string $id): ?string
    {
        $modes = self::all()[$id] ?? [];

        return count($modes) === 1 ? $modes[0] : null;
    }

    /** The theme's stylesheet as a Vite input, or null for the default theme, which has none. */
    public static function stylesheet(string $id): ?string
    {
        return $id === self::DEFAULT ? null : "resources/js/themes/{$id}/theme.css";
    }
}
