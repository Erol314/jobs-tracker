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

/** Each extra theme's theme.json, by id. */
export const themeManifests: Record<
    string,
    Record<string, unknown>
> = Object.fromEntries(
    readdirSync(new URL('../themes/', import.meta.url), {
        withFileTypes: true,
    })
        .filter((entry) => entry.isDirectory())
        .map((dir) => [
            dir.name,
            JSON.parse(
                readFileSync(
                    new URL(
                        `../themes/${dir.name}/theme.json`,
                        import.meta.url,
                    ),
                    'utf8',
                ),
            ) as Record<string, unknown>,
        ]),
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
 * The rules that set a theme's variables, strongest first, as the cascade applies them on <html>. A theme's dark look
 * (`:root[data-theme='x'].dark`) falls back to its light look, then to the app's dark one, then to :root.
 */
function cascade(theme: string): string[] {
    const light = theme.endsWith('.dark')
        ? theme.slice(0, -'.dark'.length)
        : '';
    return [...new Set([theme, ...(light ? [light, '.dark'] : []), ':root'])];
}

/** A variable's value in a theme, following var() through the theme's cascade. */
export function resolveVar(
    themes: Record<string, Record<string, string>>,
    theme: string,
    name: string,
): string | undefined {
    const rules = cascade(theme);
    const seen = new Set<string>();
    let value: string | undefined = name;
    while (value?.startsWith('--') && !seen.has(value)) {
        const key: string = value;
        seen.add(key);
        value = rules
            .map((rule) => themes[rule]?.[key])
            .find((found) => found !== undefined);
        value = value?.replace(/^var\((--[\w-]+)\)$/, '$1');
    }
    return value;
}
