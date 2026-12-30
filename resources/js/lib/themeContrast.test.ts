import { describe, expect, it } from 'vite-plus/test';
import { parse, toGamut, wcagContrast } from 'culori';
import { appCss, extraThemesCss, parseThemes, resolveVar } from './themeCss';

// Every component takes its colours from the theme variables (themeContract.test.ts enforces it), so a badge or a
// button is always some text variable on some background variable. Checking those pairs in every theme checks every
// badge in every theme, with no browser. PR #28 put white text on the light theme's lime and amber badges (about 2:1);
// this test would have failed on it. Colours that only a browser sees (see-through layers, opacity, text over images)
// are the ui-changes kit's contrast check's job.

/** WCAG 2 AA for normal text. The 3:1 large-text bar needs 24px (18.66px bold); the badges are 12px. */
const MIN_RATIO = 4.5;

type Themes = Record<string, Record<string, string>>;

/** Pairs of [text, background] beyond the automatic --X-foreground on --X ones. */
const EXTRA_PAIRS: [string, string][] = [
    ['--muted-foreground', '--background'],
    ['--muted-foreground', '--card'],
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

/** The WCAG 2 ratio of two CSS colours, after mapping each into sRGB the way a browser draws it. */
function contrast(text: string, background: string): number {
    const [a, b] = [parse(text), parse(background)];
    if (!a || !b) return Number.NaN;
    return wcagContrast(inGamut(a), inGamut(b));
}

/** Each pair below MIN_RATIO (or unreadable as a colour), in every theme, as "<theme> <text> on <bg>: <ratio>". */
function failures(themes: Themes): Record<string, string> {
    const lightVars = Object.keys(themes[':root'] ?? {});
    const found: Record<string, string> = {};
    for (const theme of Object.keys(themes)) {
        for (const [text, bg] of pairs(lightVars)) {
            const fg = resolveVar(themes, theme, text) ?? '';
            const back = resolveVar(themes, theme, bg) ?? '';
            const ratio = contrast(fg, back);
            if (!(ratio >= MIN_RATIO)) {
                found[`${theme} ${text} on ${bg}`] =
                    `${ratio.toFixed(2)}:1 (${fg} on ${back})`;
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
        // One theme in each extra theme's file.
        expect(Object.keys(themes)).toHaveLength(2 + extraThemesCss.length);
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

    it(`gives every text/background pair at least ${MIN_RATIO}:1 in every theme`, () => {
        const unexpected = Object.fromEntries(
            Object.entries(failing).filter(([pair]) => !(pair in ALLOWED)),
        );
        expect(unexpected).toEqual({});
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
});
