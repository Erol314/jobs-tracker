/// <reference types="node" />
import { describe, expect, it } from 'vite-plus/test';
import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';

// The rules that keep themes apart from the app (see README.md here): each theme is a folder that styles what the
// app already has, and nothing outside this folder knows a theme by name.

const root = new URL('../../..', import.meta.url).pathname;
const here = join(root, 'resources/js/themes');
const ids = readdirSync(here).filter((name) =>
    statSync(join(here, name)).isDirectory(),
);

/** Every file below a folder, skipping the generated and installed ones. */
const filesIn = (dir: string): string[] =>
    readdirSync(join(root, dir), { recursive: true, encoding: 'utf8' })
        .map((name) => join(dir, name))
        .filter((path) => statSync(join(root, path)).isFile());

/** The selectors of every rule in a stylesheet, at-rules (@media...) left out but their rules kept. */
const selectorsOf = (css: string): string[] => {
    const out: string[] = [];
    let prelude = '';
    for (const char of css.replace(/\/\*[\s\S]*?\*\//g, '')) {
        if (char === '{') {
            const text = prelude.trim();
            if (!text.startsWith('@')) out.push(...splitTop(text));
            prelude = '';
        } else if (char === '}' || char === ';') prelude = '';
        else prelude += char;
    }

    return out;
};
/** Splits a selector list at its commas, but not those inside :is(...) and the like. */
const splitTop = (list: string): string[] => {
    const parts: string[] = [];
    let depth = 0;
    let part = '';
    for (const char of list) {
        if (char === '(') depth++;
        if (char === ')') depth--;
        if (char === ',' && depth === 0) {
            parts.push(part.trim());
            part = '';
        } else part += char;
    }

    return [...parts, part.trim()];
};

const vueSources = filesIn('resources/js')
    .filter((path) => path.endsWith('.vue'))
    .map((path) => readFileSync(join(root, path), 'utf8'))
    .join('\n');

describe.each(ids)('theme %s', (id) => {
    const css = readFileSync(join(here, id, 'theme.css'), 'utf8');

    it('has a usable folder name, a theme.json and a theme.css', () => {
        expect(id).toMatch(/^[a-z0-9-]+$/);
        expect(id).not.toBe('default'); // that one is the app's own look
        const manifest = JSON.parse(
            readFileSync(join(here, id, 'theme.json'), 'utf8'),
        ) as { label?: unknown; modes?: unknown; minContrast?: unknown };
        expect(typeof manifest.label).toBe('string');
        expect(['undefined', 'number']).toContain(typeof manifest.minContrast);
        expect(manifest.modes).toEqual(
            expect.arrayContaining([expect.stringMatching(/^(light|dark)$/)]),
        );
        expect(existsSync(join(here, id, 'theme.css'))).toBe(true);
    });

    it('states its look as rules npm run widths can check', () => {
        // rules.json (README, "Rules of the look"): each rule names what it is about, which elements, one CSS
        // property and exactly one way to judge it.
        const file = join(here, id, 'rules.json');
        expect(existsSync(file)).toBe(true);
        const rules = JSON.parse(readFileSync(file, 'utf8')) as Record<
            string,
            unknown
        >[];
        expect(rules.length).toBeGreaterThan(0);
        const ways = ['is', 'matches', 'maxShadowBlur', 'solid'];
        for (const rule of rules) {
            expect(typeof rule.rule).toBe('string');
            expect(typeof rule.on).toBe('string');
            expect(typeof rule.css).toBe('string');
            expect(ways.filter((w) => w in rule)).toHaveLength(1);
            const known = [
                'rule',
                'on',
                'css',
                'pseudo',
                'mode',
                'except',
                'source',
                ...ways,
            ];
            expect(Object.keys(rule).filter((k) => !known.includes(k))).toEqual(
                [],
            );
            expect([undefined, '::before', '::after']).toContain(rule.pseudo);
            expect([undefined, 'light', 'dark']).toContain(rule.mode);
            if ('source' in rule)
                expect(String(rule.source)).toMatch(/^https:\/\//);
            if (typeof rule.matches === 'string')
                expect(() => new RegExp(rule.matches as string)).not.toThrow();
        }
    });

    it('styles nothing while another theme is on', () => {
        const loose = selectorsOf(css).filter(
            (selector) => !selector.startsWith(`:root[data-theme='${id}']`),
        );
        expect(loose).toEqual([]);
    });

    it('hooks only into data-slot names that the app has', () => {
        const slots = [...css.matchAll(/data-slot='([\w-]+)'/g)].map(
            (match) => match[1] ?? '',
        );
        const missing = [...new Set(slots)].filter(
            (slot) =>
                !vueSources.includes(`data-slot="${slot}"`) &&
                !vueSources.includes(`data-slot='${slot}'`),
        );
        expect(missing).toEqual([]);
    });
});

it('names no theme outside the themes folder', () => {
    const core = [
        ...filesIn('app'),
        ...filesIn('routes'),
        ...filesIn('resources/views'),
        ...filesIn('resources/css'),
        ...filesIn('resources/js').filter(
            (path) =>
                !path.startsWith('resources/js/themes/') &&
                !/^resources\/js\/(actions|routes|wayfinder)\//.test(path),
        ),
        'vite.config.ts',
    ];
    const naming = core.filter((path) => {
        const text = readFileSync(join(root, path), 'utf8');

        return ids.some((id) => new RegExp(`\\b${id}\\b`).test(text));
    });
    expect(naming).toEqual([]);
});
