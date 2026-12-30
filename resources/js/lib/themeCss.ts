/// <reference types="node" />
import { readdirSync, readFileSync } from 'node:fs';

// For the theme tests: the themes and the variables each one sets. Read from disk, because Vite hands a test an empty
// string for a CSS import, even with ?raw.

/** resources/css/app.css: the light theme (:root) and the dark one (.dark). */
export const appCss = readFileSync(
    new URL('../../css/app.css', import.meta.url),
    'utf8',
);

/** Each extra theme's theme.css (resources/js/themes/<id>/). */
export const extraThemesCss = readdirSync(
    new URL('../themes/', import.meta.url),
    {
        withFileTypes: true,
    },
)
    .filter((entry) => entry.isDirectory())
    .map((dir) =>
        readFileSync(
            new URL(`../themes/${dir.name}/theme.css`, import.meta.url),
            'utf8',
        ),
    );

/** Each theme (a rule that sets color-scheme), by selector, with its variables and their values. */
export function parseThemes(
    css: string,
): Record<string, Record<string, string>> {
    return Object.fromEntries(
        [
            ...css.matchAll(/^(\S[^{\n]*?) \{\n([^}]*?color-scheme:[^}]*)\}/gm),
        ].map(([, selector = '', body = '']) => [
            selector,
            Object.fromEntries(
                [...body.matchAll(/^\s*(--[\w-]+):\s*([^;]*);/gm)].map(
                    ([, name = '', value = '']) => [
                        name,
                        value.replace(/\s+/g, ' ').trim(),
                    ],
                ),
            ),
        ]),
    );
}

/**
 * A variable's value in a theme, following var(): first within the theme, then in :root, as the cascade does for a
 * theme class on <html>.
 */
export function resolveVar(
    themes: Record<string, Record<string, string>>,
    theme: string,
    name: string,
): string | undefined {
    const seen = new Set<string>();
    let value: string | undefined = name;
    while (value?.startsWith('--') && !seen.has(value)) {
        seen.add(value);
        value = themes[theme]?.[value] ?? themes[':root']?.[value];
        value = value?.replace(/^var\((--[\w-]+)\)$/, '$1');
    }
    return value;
}
