import { mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { afterEach, describe, expect, it } from 'vite-plus/test';
import { compareContrast } from './checks/contrast.mjs';
import { problems, report } from './report.mjs';

const colours = { text: 'rgb(0, 0, 0)', background: 'rgb(255, 255, 255)' };
const found = { n: 1, title: 'Badge', box: {}, colours };
const missing = { n: 2, title: 'Button', missing: 'Timeout 3000ms' };

describe('problems', () => {
    it('lists page errors, then missing marks with what is on the page instead', () => {
        const lines = problems({
            side: 'after',
            results: [
                {
                    shot: 'board',
                    errors: ['HTTP 500 for /board'],
                    marks: [found, missing],
                    candidates: { buttons: ['Add job', 'Save'], badges: [] },
                },
            ],
        });
        expect(lines).toEqual([
            '❌ after board: error: HTTP 500 for /board',
            '❌ after board: mark 2 "Button" not found (Timeout 3000ms)',
            '   on the page, buttons: Add job | Save',
        ]);
    });

    it('has nothing for a clean screen or one not on this side', () => {
        const lines = problems({
            side: 'before',
            results: [
                { shot: 'board', errors: [], marks: [found] },
                { shot: 'new', errors: [], skipped: true },
            ],
        });
        expect(lines).toEqual([]);
    });
});

describe('report', () => {
    let dir;
    afterEach(() => rmSync(dir, { recursive: true, force: true }));

    it('writes the problems and each mark, and counts the problems', () => {
        dir = mkdtempSync(join(tmpdir(), 'ui-changes-report-'));
        const spec = { title: 'Badges', shots: [{ name: 'board' }] };
        const sides = [
            {
                side: 'before',
                ref: 'origin/main 1111111',
                results: [{ shot: 'board', errors: [], marks: [found] }],
            },
            {
                side: 'after',
                ref: 'feat/badges 2222222',
                results: [{ shot: 'board', errors: [], marks: [missing] }],
            },
        ];
        expect(report({ dir, spec }, sides)).toBe(1);
        expect(readFileSync(join(dir, 'report.md'), 'utf8')).toBe(
            [
                '# Badges: ui-changes report',
                '',
                '- before: origin/main 1111111',
                '- after: feat/badges 2222222',
                '',
                '## Problems',
                '',
                '❌ after board: mark 2 "Button" not found (Timeout 3000ms)',
                '',
                '## Marks',
                '',
                '- board before #1 Badge: text rgb(0, 0, 0), background rgb(255, 255, 255)',
                '- board after #2 Button: not found',
                '',
                '## Contrast (new problems only)',
                '',
                'None.',
                '',
            ].join('\n'),
        );
    });
});

const lowBadge = {
    selector: '.board > div:nth-child(2) > span[data-slot="badge"]',
    text: 'Likely',
    ratio: 2.01,
    needs: '4.5:1',
    fg: '#ffffff',
    bg: '#a3e635',
    size: '9.0pt (12px) normal',
};
const oldHint = { ...lowBadge, text: 'Posted 3 days ago', ratio: 3.9 };
const overImage = {
    selector: '.hero > p',
    text: 'Welcome',
    reason: "Element's background color could not be determined due to a background image",
};
const screen = (problems, unchecked = []) => ({
    shot: 'board',
    errors: [],
    contrast: { problems, unchecked },
});

describe('compareContrast', () => {
    let dir;
    afterEach(() => dir && rmSync(dir, { recursive: true, force: true }));

    it('reports a problem the change adds, with its numbers, and counts the older ones', () => {
        const lines = compareContrast(
            screen([oldHint]),
            screen([oldHint, lowBadge]),
        );
        expect(lines).toEqual([
            '- board: ⚠️ "Likely" (.board > div:nth-child(2) > span[data-slot="badge"]): 2.01:1, needs 4.5:1' +
                ' (text #ffffff on #a3e635, 9.0pt (12px) normal)',
            '- board: 1 older problem(s) on this screen',
        ]);
        expect(lines.some((l) => l.startsWith('❌'))).toBe(false);
    });

    it('has nothing for a problem on both sides, even when markup around it moved', () => {
        const moved = {
            ...lowBadge,
            selector: '.board > div:nth-child(5) > span[data-slot="badge"]',
        };
        expect(compareContrast(screen([lowBadge]), screen([moved]))).toEqual([
            '- board: 1 older problem(s) on this screen',
        ]);
        expect(compareContrast(screen([]), screen([]))).toEqual([]);
    });

    it('counts equal problems: three equal badges before and four after is one new', () => {
        const lines = compareContrast(
            screen([lowBadge, lowBadge, lowBadge]),
            screen([lowBadge, lowBadge, lowBadge, lowBadge]),
        );
        expect(lines.filter((l) => l.includes('⚠️'))).toHaveLength(1);
    });

    it('says what the change fixed, not as a problem', () => {
        expect(compareContrast(screen([lowBadge]), screen([]))).toEqual([
            '- board: fixed "Likely" (.board > div:nth-child(2) > span[data-slot="badge"]), was 2.01:1',
        ]);
    });

    it("lists new text axe couldn't measure apart from the problems", () => {
        expect(compareContrast(screen([]), screen([], [overImage]))).toEqual([
            '- board: couldn\'t check "Welcome" (.hero > p): ' +
                "Element's background color could not be determined due to a background image",
        ]);
        expect(
            compareContrast(screen([], [overImage]), screen([], [overImage])),
        ).toEqual([]);
    });

    it('takes everything on a screen that is new in the change as new', () => {
        expect(compareContrast(null, screen([lowBadge]))).toHaveLength(1);
    });

    it('goes into report.md only once both sides are shot', () => {
        dir = mkdtempSync(join(tmpdir(), 'ui-changes-report-'));
        const spec = { title: 'Badges', shots: [{ name: 'board' }] };
        const side = (name, problems) => ({
            side: name,
            ref: name,
            results: [{ ...screen(problems), marks: [] }],
        });
        const read = () => readFileSync(join(dir, 'report.md'), 'utf8');
        expect(report({ dir, spec }, [side('after', [lowBadge])])).toBe(0);
        expect(read()).toContain(
            '## Contrast (new problems only)\n\nNeeds both sides.',
        );
        report({ dir, spec }, [side('before', []), side('after', [lowBadge])]);
        expect(read()).toContain('- board: ⚠️ "Likely"');
    });
});
