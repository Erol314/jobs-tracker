import { describe, expect, it } from 'vite-plus/test';
import { prSection } from './pr-images.mjs';

describe('prSection', () => {
    it('shows the contact sheet, each screen with its marks, then the full-size pairs', () => {
        const spec = {
            shots: [
                {
                    name: 'board',
                    title: 'Board header',
                    description: 'Only in Claude Code mode.',
                    before: { marks: [{ n: 1, title: 'Only "Add job"' }] },
                    after: { marks: [{ n: 1, title: 'Check N waiting' }] },
                },
                { name: 'new-page', title: 'New page' },
            ],
        };
        const raw = (file) => `https://gist.example/raw/${file}`;
        const has = (file) => file !== 'before-new-page.png';
        expect(prSection(spec, raw, has, 'https://gist.example')).toBe(
            [
                '## Before / after',
                '',
                '![Before and after: all screens](https://gist.example/raw/contact.png)',
                '',
                '**Board header.** Only in Claude Code mode.',
                '',
                '- Before: 1. Only "Add job"',
                '- After: 1. Check N waiting',
                '',
                '**New page.**',
                '',
                '<details><summary>Full-size screenshots</summary>',
                '',
                '### Board header',
                '',
                '| Before | After |',
                '| --- | --- |',
                '| ![before](https://gist.example/raw/before-board.png) | ' +
                    '![after](https://gist.example/raw/after-board.png) |',
                '',
                '### New page',
                '',
                '| Before | After |',
                '| --- | --- |',
                '| (new) | ![after](https://gist.example/raw/after-new-page.png) |',
                '',
                '</details>',
                '',
                '<sub>Demo data only. Images: https://gist.example</sub>',
            ].join('\n'),
        );
    });
});
