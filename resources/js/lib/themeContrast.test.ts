import { describe, expect, it } from 'vite-plus/test';
import { blend, parse, toGamut, wcagContrast, wcagLuminance } from 'culori';
import {
    appCss,
    extraThemesCss,
    parseThemes,
    resolveVar,
    themeManifests,
} from './themeCss';

// Every component takes its colours from the theme variables (themeContract.test.ts enforces it), so a badge or a
// button is always some text variable on some background variable. Checking those pairs in every theme checks every
// badge in every theme, with no browser. PR #28 put white text on the light theme's lime and amber badges (about 2:1);
// this test would have failed on it. A see-through background is laid over the theme's --backdrop, the colour behind
// it where text is hardest to read (for a glass theme, black behind a light look and white behind a dark one: it shows
// pictures as they are). A surface that always lies on the page or the sidebar (PARENTS) is laid over that first, the
// thinner of the two counting. What only a browser sees (blur, opacity on text, text over images) is the ui-changes
// kit's contrast check's job.

/** WCAG 2 AA for normal text. The 3:1 large-text bar needs 24px (18.66px bold); the badges are 12px. */
const MIN_RATIO = 4.5;

type Manifests = Record<string, Record<string, unknown>>;

/** The bar for one look: 4.5:1, or more when its theme.json asks for it ("minContrast": 7 is WCAG AAA). */
function minRatio(theme: string, manifests: Manifests): number {
    const id = theme.match(/data-theme='([\w-]+)'/)?.[1] ?? '';
    const asked = manifests[id]?.minContrast;
    return typeof asked === 'number' ? Math.max(asked, MIN_RATIO) : MIN_RATIO;
}

type Themes = Record<string, Record<string, string>>;

/** Pairs of [text, background] beyond the automatic --X-foreground on --X ones. */
const EXTRA_PAIRS: [string, string][] = [
    ['--muted-foreground', '--background'],
    ['--muted-foreground', '--card'],
    ['--destructive', '--background'], // error text, delete actions
    ['--destructive', '--card'],
    ...['success', 'warning', 'danger', 'info'].flatMap(
        (s): [string, string][] => [
            [`--${s}`, `--${s}-soft`], // text-warning on bg-warning-soft
            [`--${s}`, '--card'], // text-danger on bg-card
        ],
    ),
];

/**
 * Failing pairs allowed on purpose, by "<theme> <text> on <background>", each with its reason. Only text that carries
 * no meaning may go here: an authentic historical look (say, disabled grey on Windows 95 grey) or disabled text,
 * which WCAG exempts. Body text, verdicts, status and destructive actions must always pass. See issue #62.
 */
const ALLOWED: Record<string, string> = {};

/** Every --X-foreground with its --X (and --foreground on --background), plus the EXTRA_PAIRS a theme sets. */
function pairs(vars: string[]): [string, string][] {
    const auto = vars.flatMap((v): [string, string][] => {
        if (v === '--foreground') return [[v, '--background']];
        const base = v.match(/^(--[\w-]+)-foreground$/)?.[1];
        return base && vars.includes(base) ? [[v, base]] : [];
    });
    const extra = EXTRA_PAIRS.filter((p) => p.every((v) => vars.includes(v)));
    return [...auto, ...extra];
}

// CSS Color 4 gamut mapping: lower the chroma in OKLCH until the colour fits sRGB.
const inGamut = toGamut('rgb', 'oklch');

const seeThrough = (colour: { alpha?: number }): boolean =>
    (colour.alpha ?? 1) < 1;

/**
 * What a surface always lies on: cards, buttons and hover fills sit on the page or in the sidebar, never straight on
 * the picture. Menus and tooltips float over anything, so they have none.
 */
const PARENTS: Record<string, string[]> = Object.fromEntries(
    ['--card', '--secondary', '--muted', '--accent'].map((v) => [
        v,
        ['--background', '--sidebar'],
    ]),
);
PARENTS['--sidebar-accent'] = ['--sidebar'];
PARENTS['--sidebar-primary'] = ['--sidebar'];

/**
 * The WCAG 2 ratio of two CSS colours, after mapping each into sRGB the way a browser draws it. The background is laid
 * over the layers under it (top first, the last one solid), see-through text over that.
 */
function contrast(
    text: string,
    background: string,
    ...under: string[]
): number {
    const a = parse(text);
    const layers = [background, ...under.filter(Boolean)].map(parse);
    if (!a || layers.some((layer) => !layer)) return Number.NaN;
    let back;
    for (const layer of layers.reverse()) {
        const colour = inGamut(layer!);
        back = !back || !seeThrough(colour) ? colour : blend([back, colour]);
    }
    if (!back || seeThrough(back)) return Number.NaN;
    const fore = seeThrough(a) ? blend([back, inGamut(a)]) : inGamut(a);
    return wcagContrast(fore, back);
}

/** Each pair below its theme's bar (or unreadable as a colour), in every theme, as "<theme> <text> on <bg>". */
function failures(
    themes: Themes,
    manifests: Manifests = themeManifests,
    pick = pairs,
    bar?: number,
): Record<string, string> {
    const lightVars = Object.keys(themes[':root'] ?? {});
    const found: Record<string, string> = {};
    for (const theme of Object.keys(themes)) {
        const min = bar ?? minRatio(theme, manifests);
        for (const [text, bg] of pick(lightVars)) {
            const fg = resolveVar(themes, theme, text) ?? '';
            const back = resolveVar(themes, theme, bg) ?? '';
            const under = resolveVar(themes, theme, '--backdrop') ?? '';
            const parents = (PARENTS[bg] ?? ['']).map((v) =>
                v ? (resolveVar(themes, theme, v) ?? '') : '',
            );
            const [ratio = Number.NaN, parent = ''] =
                parents
                    .map((p) => [contrast(fg, back, p, under), p] as const)
                    .sort(([x], [y]) => (Number.isNaN(x) ? -1 : x - y))[0] ??
                [];
            if (!(ratio >= min)) {
                const layers = [back, parent, under].filter(Boolean);
                found[`${theme} ${text} on ${bg}`] =
                    `${ratio.toFixed(2)}:1, needs ${min}:1 (${fg} on ${layers.join(' over ')})`;
            }
        }
    }
    return found;
}

/** app.css, then each extra theme, as the app loads them. */
const themes = parseThemes([appCss, ...extraThemesCss].join('\n'));
const failing = failures(themes);

describe('theme contrast', () => {
    it('finds the themes and their pairs', () => {
        expect(Object.keys(themes)).toEqual(
            expect.arrayContaining([':root', '.dark']),
        );
        // At least one theme (a rule that sets color-scheme) in each extra theme's file: its dark look is another.
        for (const css of extraThemesCss) {
            expect(Object.keys(parseThemes(css)).length).toBeGreaterThan(0);
        }
        const found = pairs(Object.keys(themes[':root'] ?? {}));
        expect(found).toEqual(expect.arrayContaining(EXTRA_PAIRS)); // none renamed away
        expect(found).toEqual(
            expect.arrayContaining([
                ['--verdict-likely-foreground', '--verdict-likely'],
                ['--card-foreground', '--card'],
                ['--foreground', '--background'],
            ]),
        );
    });

    it(`gives every text/background pair at least ${MIN_RATIO}:1 (or its theme's minContrast) in every theme`, () => {
        const unexpected = Object.fromEntries(
            Object.entries(failing).filter(([pair]) => !(pair in ALLOWED)),
        );
        expect(unexpected).toEqual({});
    });

    it('gives the focus ring 3:1 on the page and on a card in every theme', () => {
        // WCAG 1.4.11: what shows the focus needs 3:1 against what is next to it, not text's 4.5:1.
        const ring = (): [string, string][] => [
            ['--ring', '--background'],
            ['--ring', '--card'],
        ];
        expect(failures(themes, themeManifests, ring, 3)).toEqual({});
    });

    it('allows only pairs that still fail', () => {
        expect(Object.keys(ALLOWED).filter((p) => !(p in failing))).toEqual([]);
    });

    it('catches a 2:1 badge, as PR #28 had, through var() in a theme', () => {
        const sample = parseThemes(
            [
                ':root {',
                '    color-scheme: light;',
                '    --foreground: oklch(0.265 0.014 67.2);',
                '    --background: oklch(0.965 0.007 80.7);',
                '    --verdict-likely: oklch(0.768 0.233 130.85);',
                '    --verdict-likely-foreground: oklch(0.99 0 0);',
                '}',
                '.dark {',
                '    color-scheme: dark;',
                '    --verdict-likely: var(--success);',
                '}',
            ].join('\n'),
        );
        expect(Object.keys(failures(sample))).toEqual([
            ':root --verdict-likely-foreground on --verdict-likely',
            // .dark points at --success, which it doesn't set: an unknown colour fails too.
            '.dark --verdict-likely-foreground on --verdict-likely',
        ]);
        expect(
            contrast('oklch(0.99 0 0)', 'oklch(0.768 0.233 130.85)'),
        ).toBeLessThan(2.2);
    });

    it('holds a theme that asks for more to its own bar', () => {
        const sample = parseThemes(
            [
                ':root {',
                '    color-scheme: light;',
                '    --background: #fff;',
                '    --foreground: #000;',
                '}',
                ":root[data-theme='strict'] {",
                '    color-scheme: light;',
                '    --foreground: #6e6e6e;', // 5.1:1 on white: passes 4.5, fails 7
                '}',
            ].join('\n'),
        );
        expect(Object.keys(failures(sample, {}))).toEqual([]);
        expect(
            Object.keys(failures(sample, { strict: { minContrast: 7 } })),
        ).toEqual([":root[data-theme='strict'] --foreground on --background"]);
        // A bar below WCAG AA is no bar: 4.5 still holds.
        expect(
            minRatio(":root[data-theme='strict']", {
                strict: { minContrast: 3 },
            }),
        ).toBe(MIN_RATIO);
    });

    it('lays a see-through background over the backdrop', () => {
        // White at 50% over black is mid grey: black text on it is about 5.3:1, not the 21:1 of solid white.
        const ratio = contrast('#000', 'rgb(255 255 255 / 0.5)', '#000');
        expect(ratio).toBeGreaterThan(5);
        expect(ratio).toBeLessThan(5.6);
        // With nothing solid behind it, the colour is unknown, so the pair fails.
        expect(contrast('#000', 'rgb(255 255 255 / 0.5)')).toBeNaN();
        expect(contrast('#000', '#fff8', '#0008')).toBeNaN();
    });

    it("falls back from a theme's dark look to its light look, as the cascade does", () => {
        const sample = parseThemes(
            [
                ':root {',
                '    color-scheme: light;',
                '    --background: #fff;',
                '    --foreground: #000;',
                '}',
                '.dark {',
                '    color-scheme: dark;',
                '    --background: #000;',
                '    --foreground: #fff;',
                '}',
                ":root[data-theme='glass'] {",
                '    color-scheme: light;',
                '    --background: rgb(255 255 255 / 0.5);',
                '    --backdrop: #000;',
                '}',
                ":root[data-theme='glass'].dark {",
                '    color-scheme: dark;',
                '    --foreground: #eee;',
                '}',
            ].join('\n'),
        );
        // The dark look sets no --background: it gets the light look's see-through white over its --backdrop, and
        // light text on that mid grey fails (3.4:1), where .dark's black would have passed.
        expect(Object.keys(failures(sample))).toEqual([
            ":root[data-theme='glass'].dark --foreground on --background",
        ]);
    });
});

const luminance = (colour: string): number => {
    const parsed = parse(colour);
    return parsed ? wcagLuminance(inGamut(parsed)) : Number.NaN;
};
describe('wallpaper themes', () => {
    const shows = Object.entries(themeManifests).filter(
        ([, manifest]) => manifest.wallpaper === true,
    );

    it.each(shows.map(([id]) => id))(
        '%s checks its text over any picture',
        (id) => {
            // Pictures are shown as they are, so the backdrop is the worst any picture can be: black behind the light
            // look's dark text, white behind the dark look's light text.
            const light = `:root[data-theme='${id}']`;
            const dark = `${light}.dark`;
            expect(
                luminance(resolveVar(themes, light, '--backdrop') ?? ''),
            ).toBe(0);
            if (dark in themes) {
                expect(
                    luminance(resolveVar(themes, dark, '--backdrop') ?? ''),
                ).toBe(1);
            }
        },
    );

    it("keeps each theme's own wallpaper within its backdrop", () => {
        let checked = 0;
        for (const theme of Object.keys(themes)) {
            const backdrop = resolveVar(themes, theme, '--backdrop');
            const own = themes[theme]?.['--theme-wallpaper'];
            if (!backdrop || !own) continue;
            // A dark-only theme's one look has no .dark in its selector.
            const id = /data-theme='([^']+)'/.exec(theme)?.[1] ?? '';
            const dark =
                theme.endsWith('.dark') ||
                JSON.stringify(themeManifests[id]?.modes) === '["dark"]';
            for (const colour of own.match(
                /oklch\([^)]*\)|rgb\([^)]*\)|#[0-9a-f]{3,8}\b/gi,
            ) ?? []) {
                const [c, b] = [luminance(colour), luminance(backdrop)];
                expect(dark ? c <= b : c >= b, `${theme} ${colour}`).toBe(true);
                checked++;
            }
        }
        expect(checked).toBeGreaterThan(0);
    });
});
