/// <reference types="node" />
import { existsSync, readdirSync, readFileSync } from 'node:fs';

// For the theme tests and the theme previews (vite.config.ts): the themes and the variables each one sets. Read from
// disk, because Vite hands a test an empty string for a CSS import, even with ?raw.

const read = (path: string): string =>
    readFileSync(new URL(path, import.meta.url), 'utf8');

/**
 * The theme files as they are on disk now. The dev server calls it again when one changes (vite.config.ts), so a
 * theme's card follows its CSS without a restart.
 */
export function readThemeFiles(): {
    appCss: string;
    themeCssById: Record<string, string>;
    themeManifests: Record<string, Record<string, unknown>>;
} {
    const ids = readdirSync(new URL('../themes/', import.meta.url), {
        withFileTypes: true,
    })
        .filter((entry) => entry.isDirectory())
        .map((dir) => dir.name)
        // A theme still being made (one of its two files not there yet) is skipped until it is whole.
        .filter((id) =>
            ['theme.css', 'theme.json'].every((file) =>
                existsSync(new URL(`../themes/${id}/${file}`, import.meta.url)),
            ),
        );
    return {
        appCss: read('../../css/app.css'),
        themeCssById: Object.fromEntries(
            ids.map((id) => [id, read(`../themes/${id}/theme.css`)]),
        ),
        themeManifests: Object.fromEntries(
            ids.map((id) => [
                id,
                JSON.parse(read(`../themes/${id}/theme.json`)) as Record<
                    string,
                    unknown
                >,
            ]),
        ),
    };
}

const files = readThemeFiles();

/** resources/css/app.css: the light theme (:root) and the dark one (.dark). */
export const appCss = files.appCss;

/** Each extra theme's theme.css (resources/js/themes/<id>/), by id. */
export const themeCssById = files.themeCssById;

/** Each extra theme's theme.css. */
export const extraThemesCss = Object.values(themeCssById);

/** Each extra theme's theme.json, by id. */
export const themeManifests = files.themeManifests;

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
