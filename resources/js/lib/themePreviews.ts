import { parseThemes, resolveVar } from './themeCss';

// The colours of each theme's looks, for the cards in Settings → Appearance. Read from the themes' own CSS at build
// time (vite.config.ts serves them as virtual:theme-previews), so a card can't drift from its theme, and no theme's
// stylesheet has to be loaded to show it.

/** One look of a theme, as a tiny app window: page, sidebar, cards, text, the main button, lines. */
export type ThemePreview = {
    page: string;
    side: string;
    card: string;
    text: string;
    accent: string;
    line: string;
};

export type ThemeLooks = { light?: ThemePreview; dark?: ThemePreview };

type Mode = 'light' | 'dark';

/** Which variable each part takes. The page shows a theme's own wallpaper when it has one (the glass themes). */
const PARTS: Record<Exclude<keyof ThemePreview, 'page'>, string> = {
    side: '--sidebar',
    card: '--card',
    text: '--foreground',
    accent: '--primary',
    line: '--border',
};

/** The rule that holds a look: the app's own for the default theme; a dark-only theme's dark look is its base rule. */
function lookRule(id: string, mode: Mode, modes: Mode[]): string {
    if (id === 'default') {
        return mode === 'dark' ? '.dark' : ':root';
    }
    const base = `:root[data-theme='${id}']`;
    return mode === 'dark' && modes.includes('light') ? `${base}.dark` : base;
}

function previewOf(
    themes: Record<string, Record<string, string>>,
    rule: string,
): ThemePreview {
    const read = (name: string) => resolveVar(themes, rule, name) ?? '';
    const parts = Object.fromEntries(
        Object.entries(PARTS).map(([part, name]) => [part, read(name)]),
    ) as Omit<ThemePreview, 'page'>;
    return {
        page:
            resolveVar(themes, rule, '--theme-wallpaper') ??
            read('--background'),
        ...parts,
    };
}

const modesOf = (manifest: Record<string, unknown> | undefined): Mode[] => {
    const modes = manifest?.modes;
    return Array.isArray(modes)
        ? modes.filter((m): m is Mode => m === 'light' || m === 'dark')
        : ['light', 'dark'];
};

/** Every theme's looks, the default one included, from app.css and each theme's theme.css and theme.json. */
export function previewsFrom(
    appCss: string,
    themeCss: Record<string, string>,
    manifests: Record<string, Record<string, unknown>>,
): Record<string, ThemeLooks> {
    const themes = parseThemes([appCss, ...Object.values(themeCss)].join('\n'));
    const ids = ['default', ...Object.keys(themeCss)];
    return Object.fromEntries(
        ids.map((id) => {
            const modes =
                id === 'default'
                    ? (['light', 'dark'] as Mode[])
                    : modesOf(manifests[id]);
            const looks = Object.fromEntries(
                modes.map((mode) => [
                    mode,
                    previewOf(themes, lookRule(id, mode, modes)),
                ]),
            ) as ThemeLooks;
            return [id, looks];
        }),
    );
}
