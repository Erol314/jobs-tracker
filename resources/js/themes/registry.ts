// The looks the owner can pick. Each theme is a folder here with a theme.json (what the settings page shows) and a
// theme.css (its look, sent only to those who picked it): adding a theme means adding a folder, and nothing outside
// this folder names one. See README.md here.

export type ThemeMode = 'light' | 'dark';

export type Theme = {
    id: string;
    label: string;
    /** ['light'] for a theme that has no dark look: light / dark / system then stays light. */
    modes: ThemeMode[];
};

type Manifest = Omit<Theme, 'id'>;

export const DEFAULT_THEME: Theme = {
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

export const hasDark = (id: string): boolean =>
    themeById(id).modes.includes('dark');
