import { describe, expect, it } from 'vite-plus/test';
import { cropBox, prSection } from './pr-images.mjs';

describe('prSection', () => {
    it('shows each screen cropped under its marks, then the full-size pairs', () => {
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
        const has = (file) =>
            ![
                'before-new-page.png',
                'before-new-page-crop.png',
                'after-new-page-crop.png',
            ].includes(file);
        expect(prSection(spec, raw, has, 'https://gist.example')).toBe(
            [
                '## Before / after',
                '',
                '**Board header.** Only in Claude Code mode.',
                '',
                'Before: 1. Only "Add job"',
                '',
                '![before, cropped](https://gist.example/raw/before-board-crop.png)',
                '',
                'After: 1. Check N waiting',
                '',
                '![after, cropped](https://gist.example/raw/after-board-crop.png)',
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

describe('cropBox', () => {
    const image = { width: 1400, height: 900 };

    it('covers every mark with room around it', () => {
        const boxes = [
            { x: 272, y: 473, width: 368, height: 38 },
            { x: 272, y: 567, width: 752, height: 52 },
        ];
        expect(cropBox(boxes, image)).toEqual({
            x: 232,
            y: 433,
            width: 832,
            height: 226,
        });
    });

    it('grows a small mark to the minimum, inside the image', () => {
        expect(
            cropBox([{ x: 10, y: 870, width: 20, height: 20 }], image),
        ).toEqual({
            x: 0,
            y: 700,
            width: 640,
            height: 200,
        });
    });

    it('is null for a screen without marks', () => {
        expect(cropBox([], image)).toBeNull();
    });
});
