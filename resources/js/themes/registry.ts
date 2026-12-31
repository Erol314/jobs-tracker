// The looks the owner can pick. Each theme is a folder here with a theme.json (what the settings page shows) and a
// theme.css (its look, sent only to those who picked it): adding a theme means adding a folder, and nothing outside
// this folder names one. See README.md here.

type ThemeMode = 'light' | 'dark';

export type Theme = {
    id: string;
    label: string;
    /** ['light'] or ['dark'] for a theme with one look: light / dark / system then keeps that one. */
    modes: ThemeMode[];
    /** It shows a picture behind the app: Settings then offers the Background picker. */
    wallpaper?: boolean;
    /** A line shown under the theme picker while this theme is on. */
    note?: string;
    /** Made for people whose system asks for more contrast: Settings points to it then. */
    forContrast?: boolean;
};

type Manifest = Omit<Theme, 'id'>;

const DEFAULT_THEME: Theme = {
    id: 'default',
    label: 'Default',
    modes: ['light', 'dark'],
};

const found = import.meta.glob<Manifest>('./*/theme.json', {
    eager: true,
    import: 'default',
});

export const themes: Theme[] = [
    DEFAULT_THEME,
    ...Object.entries(found).map(([path, manifest]) => ({
        ...manifest,
        id: path.split('/')[1] ?? '',
    })),
];

export const themeById = (id: string | undefined): Theme =>
    themes.find((theme) => theme.id === id) ?? DEFAULT_THEME;

/** The theme on the page now: app.blade.php puts its id on <html>. */
export const activeThemeId = (): string =>
    typeof document === 'undefined'
        ? DEFAULT_THEME.id
        : (document.documentElement.dataset.theme ?? DEFAULT_THEME.id);

/**
 * The theme to point to when the system asks for more contrast and the one on isn't made for it, or null. Settings
 * only suggests it: switching by itself would override the owner's pick, and the server can't see the system's wish.
 */
export const contrastSuggestion = (
    list: Theme[],
    activeId: string,
    systemWantsMore: boolean,
): Theme | null => {
    if (!systemWantsMore || themeById(activeId).forContrast) {
        return null;
    }

    return list.find((theme) => theme.forContrast) ?? null;
};

/** The one look of a theme that has only one, which then holds whatever the owner picks. */
export const onlyMode = (id: string): ThemeMode | null => {
    const { modes } = themeById(id);

    return modes.length === 1 ? (modes[0] ?? null) : null;
};
