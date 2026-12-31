import { describe, expect, it } from 'vite-plus/test';
import { parse } from 'culori';
import previews from 'virtual:theme-previews';
import { themes } from '@/themes/registry';
import { appCss, themeCssById, themeManifests } from './themeCss';
import { previewsFrom } from './themePreviews';

describe('theme previews', () => {
    it("serves what the themes' CSS says, through the Vite plugin", () => {
        expect(previews).toEqual(
            previewsFrom(appCss, themeCssById, themeManifests),
        );
    });

    it('has every look of every theme, in colours a browser can draw', () => {
        for (const theme of themes) {
            const looks = previews[theme.id];
            expect(Object.keys(looks ?? {}).sort(), theme.id).toEqual(
                [...theme.modes].sort(),
            );
            for (const [mode, look] of Object.entries(looks ?? {})) {
                for (const [part, value] of Object.entries(look)) {
                    const where = `${theme.id} ${mode} ${part}: ${value}`;
                    // Nothing left pointing at a variable: on the settings page it would take the current theme's.
                    expect(value, where).not.toMatch(/var\(/);
                    if (part === 'page' && value.includes('gradient(')) {
                        continue; // a glass theme's own wallpaper
                    }
                    expect(parse(value), where).toBeDefined();
                }
            }
        }
    });

    it("reads a dark-only theme's look from its base rule, and a dark look's gaps from its light one", () => {
        const css = [
            ':root {',
            '    color-scheme: light;',
            '    --background: #fff;',
            '    --foreground: #000;',
            '    --card: #fff;',
            '    --sidebar: #eee;',
            '    --primary: #00f;',
            '    --border: #ccc;',
            '}',
            '.dark {',
            '    color-scheme: dark;',
            '    --background: #000;',
            '    --foreground: #fff;',
            '}',
        ].join('\n');
        const night = [
            ":root[data-theme='night'] {",
            '    color-scheme: dark;',
            '    --background: #010;',
            '    --primary: #0f0;',
            '}',
        ].join('\n');
        const both = [
            ":root[data-theme='both'] {",
            '    color-scheme: light;',
            '    --primary: #f00;',
            '}',
            ":root[data-theme='both'].dark {",
            '    color-scheme: dark;',
            '    --card: #222;',
            '}',
        ].join('\n');
        const out = previewsFrom(
            css,
            { night, both },
            { night: { modes: ['dark'] }, both: { modes: ['light', 'dark'] } },
        );
        expect(Object.keys(out.night ?? {})).toEqual(['dark']);
        expect(out.night?.dark).toEqual(
            expect.objectContaining({ page: '#010', accent: '#0f0' }),
        );
        // The dark look sets only --card: its button colour comes from its light look, its page from the app's dark.
        expect(out.both?.dark).toEqual(
            expect.objectContaining({
                card: '#222',
                accent: '#f00',
                page: '#000',
            }),
        );
    });
});
