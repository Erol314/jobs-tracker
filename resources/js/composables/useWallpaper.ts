import { ref } from 'vue';
import { setCookie } from '@/composables/useAppearance';

// Which picture a see-through theme shows behind the app (Settings → Appearance → Background). The server puts the
// picked one on <html> for the first paint (app/Support/Wallpapers.php); a pick here swaps it at once.

/** The sharp picture and its blurred copy (for panels that look frosted), for each look. */
export type WallpaperFiles = {
    light: string;
    dark: string;
    frostLight: string;
    frostDark: string;
};
export type Wallpaper = WallpaperFiles & { id: string; label: string };

/** The theme's own background, no picture. */
export const NO_WALLPAPER = 'none';

const KEY = 'wallpaper';
/** The picked wallpaper's files, for the other tabs: they switch along without asking the server. */
const FILES_KEY = 'wallpaper-files';

const wallpaper = ref<string>(NO_WALLPAPER);

/** Each file's CSS variable on <html>, as app/Support/Wallpapers.php names them. */
const VARIABLES: Record<keyof WallpaperFiles, string> = {
    light: '--app-wallpaper-light',
    dark: '--app-wallpaper-dark',
    frostLight: '--app-wallpaper-frost-light',
    frostDark: '--app-wallpaper-frost-dark',
};

/** The files of a preset or upload the server sent, without its other fields. */
export const filesOf = (w: WallpaperFiles): WallpaperFiles => ({
    light: w.light,
    dark: w.dark,
    frostLight: w.frostLight,
    frostDark: w.frostDark,
});

/** Sets the variables a theme draws its wallpaper from; without files the theme falls back to its own. */
function applyWallpaper(files: WallpaperFiles | null): void {
    const style = document.documentElement.style;
    for (const [key, name] of Object.entries(VARIABLES)) {
        const file = files?.[key as keyof WallpaperFiles];
        if (file) {
            style.setProperty(name, `url('${file}') center / cover`);
        } else {
            style.removeProperty(name);
        }
    }
}

/** `current` is the choice the server read from the cookie. */
export function useWallpaper(current: string) {
    wallpaper.value = current;

    function pickWallpaper(id: string, files: WallpaperFiles | null): void {
        localStorage.setItem(FILES_KEY, files ? JSON.stringify(files) : '');
        localStorage.setItem(KEY, id);
        setCookie(KEY, id);
        wallpaper.value = id;
        applyWallpaper(files);
    }

    return { wallpaper, pickWallpaper };
}

/** A wallpaper picked in another tab is put on in this one too. */
export function initializeWallpaperSync(): void {
    if (typeof window === 'undefined') return;
    window.addEventListener('storage', (event) => {
        if (event.key !== KEY || !event.newValue) return;
        const files = localStorage.getItem(FILES_KEY);
        wallpaper.value = event.newValue;
        applyWallpaper(files ? (JSON.parse(files) as WallpaperFiles) : null);
    });
}
