/// <reference types="node" />
import { describe, expect, it } from 'vite-plus/test';
import { readFileSync } from 'node:fs';

// Components colour themselves through the theme variables in resources/css/app.css (text-danger, bg-card, ...), so
// that a palette or a later theme only has to change those values. A fixed Tailwind colour (text-red-600, or
// dark:text-red-300 next to it) would stay the same whatever the theme says. This test finds them. dark: with a theme
// variable (dark:bg-input/30, as shadcn-vue does) is fine: it still follows the theme.

const files = import.meta.glob<string>(
    [
        '../**/*.vue',
        '../**/*.ts',
        '!../**/*.test.ts',
        '!../components/ui/**', // shadcn-vue, kept as generated
        '!../actions/**',
        '!../routes/**',
        '!../wayfinder/**',
    ],
    { query: '?raw', import: 'default', eager: true },
);

/** Files that may use fixed colours, and why. */
const ALLOWED: Record<string, string> = {
    'composables/useReplies.ts':
        'one colour per kind of reply and per company: labels, not status',
    'components/replies/CompanyAvatar.vue':
        'white initials on those company colours',
    'components/sources/BoardLogo.vue':
        'job board logos are drawn for a white ground',
    'components/HighlightText.vue': 'search matches look like a highlighter',
    'components/AppHeader.vue': 'starter-kit layout the app does not use',
    'layouts/auth/AuthSplitLayout.vue':
        'starter-kit layout the app does not use',
    'layouts/auth/AuthCardLayout.vue':
        'starter-kit layout the app does not use',
    'components/PlaceholderPattern.vue':
        'starter-kit placeholder the app does not use',
};

const UTILITY =
    'bg|text|border|ring|fill|stroke|decoration|outline|divide|from|via|to|shadow|accent|caret|placeholder';
const PALETTE = [
    'red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue',
    'indigo|violet|purple|fuchsia|pink|rose|slate|gray|zinc|neutral|stone',
].join('|');

const FIXED = new RegExp(
    `(?<![\\w-])(?:[\\w-]+:)*(?:${UTILITY})-(?:(?:${PALETTE})-\\d{2,3}|white|black)(?![\\w-])`,
    'g',
);

const offences = Object.entries(files).flatMap(([path, source]) => {
    const file = path.replace(/^\.\.\//, '');
    if (file in ALLOWED) return [];
    return (source.match(FIXED) ?? []).map((cls) => `${file}: ${cls}`);
});

// Read from disk: Vite hands a test an empty string for a CSS import, even with ?raw.
const css = readFileSync(new URL('../../css/app.css', import.meta.url), 'utf8');

/** Each theme in app.css (a rule that sets color-scheme) and the variables it sets. */
const themes: Record<string, string[]> = Object.fromEntries(
    [...css.matchAll(/^(\S[^{\n]*?) \{\n([^}]*?color-scheme:[^}]*)\}/gm)].map(
        ([, selector = '', body = '']): [string, string[]] => [
            selector,
            [...body.matchAll(/^\s*(--[\w-]+):/gm)].map(
                ([, name = '']) => name,
            ),
        ],
    ),
);

describe('theme contract', () => {
    it('finds the components', () => {
        expect(Object.keys(files).length).toBeGreaterThan(50);
    });

    it('colours components only through theme variables', () => {
        expect(offences).toEqual([]);
    });

    it('has every theme set every variable the light theme sets', () => {
        const { ':root': light = [], ...others } = themes;
        expect(light).toContain('--verdict-likely');
        expect(Object.keys(others)).toContain('.dark');
        for (const [selector, vars] of Object.entries(others)) {
            const missing = light.filter(
                (v) => v !== '--radius' && !vars.includes(v),
            );
            expect(missing, selector).toEqual([]);
        }
    });

    it('allows only files that still exist', () => {
        const known = new Set(
            Object.keys(files).map((p) => p.replace(/^\.\.\//, '')),
        );
        expect(Object.keys(ALLOWED).filter((f) => !known.has(f))).toEqual([]);
    });

    it('catches fixed colours and lets theme variables through', () => {
        const sample = [
            'text-red-600 hover:bg-amber-500/10 dark:text-red-300 bg-white',
            'dark:bg-input/30 text-danger bg-success-soft whitespace-pre',
        ].join(' ');
        expect(sample.match(FIXED)).toEqual([
            'text-red-600',
            'hover:bg-amber-500',
            'dark:text-red-300',
            'bg-white',
        ]);
    });
});
