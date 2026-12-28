import { mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { afterEach, describe, expect, it } from 'vite-plus/test';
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
            ].join('\n'),
        );
    });
});
