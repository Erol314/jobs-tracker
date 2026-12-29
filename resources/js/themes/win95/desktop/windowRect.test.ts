import { describe, expect, it } from 'vite-plus/test';
import { edgesAt, fitRect, moveRect, resizeRect } from './windowRect';

const rect = { x: 100, y: 50, w: 600, h: 400 };
const desk = { w: 1280, h: 770 };
const min = { w: 360, h: 200 };

describe('a window', () => {
    it('is pulled by its sides and corners only', () => {
        expect(edgesAt(rect, 101, 200, 4)).toBe('w');
        expect(edgesAt(rect, 699, 449, 4)).toBe('se');
        expect(edgesAt(rect, 110, 51, 4)).toBe('nw');
        expect(edgesAt(rect, 400, 52, 4)).toBe('n');
        expect(edgesAt(rect, 110, 62, 4)).toBe('');
        expect(edgesAt(rect, 400, 200, 4)).toBe('');
        expect(edgesAt(rect, 99, 200, 4)).toBe('');
    });

    it('moves, but its title bar stays in reach', () => {
        expect(moveRect(rect, 30, -20, desk)).toEqual({
            ...rect,
            x: 130,
            y: 30,
        });
        expect(moveRect(rect, -5000, -5000, desk)).toMatchObject({
            x: -520,
            y: 0,
        });
        expect(moveRect(rect, 5000, 5000, desk)).toMatchObject({
            x: 1200,
            y: 744,
        });
    });

    it('resizes from the pulled side and keeps the other one still', () => {
        expect(resizeRect(rect, 'se', 50, 20, min, desk)).toEqual({
            x: 100,
            y: 50,
            w: 650,
            h: 420,
        });
        expect(resizeRect(rect, 'nw', 40, 10, min, desk)).toEqual({
            x: 140,
            y: 60,
            w: 560,
            h: 390,
        });
    });

    it('neither shrinks below its least size nor leaves the desktop', () => {
        expect(resizeRect(rect, 'nw', 5000, 5000, min, desk)).toEqual({
            x: 340,
            y: 250,
            w: 360,
            h: 200,
        });
        expect(resizeRect(rect, 'se', 5000, 5000, min, desk)).toMatchObject({
            w: 1180,
            h: 720,
        });
    });

    it('stays beside a pinned side panel', () => {
        const beside = { ...desk, left: 224 };
        expect(fitRect(rect, beside)).toEqual({ ...rect, x: 224 });
        expect(moveRect(rect, -5000, 0, beside).x).toBe(224);
        expect(
            resizeRect({ ...rect, x: 300 }, 'w', -5000, 0, min, beside),
        ).toMatchObject({ x: 224, w: rect.w + 76 });
        expect(fitRect({ ...rect, x: 0, w: desk.w }, beside)).toMatchObject({
            x: 224,
            w: desk.w - 224,
        });
    });

    it('fits a smaller screen than the one it was left on', () => {
        expect(
            fitRect({ x: 1500, y: 900, w: 1600, h: 1000 }, { w: 800, h: 570 }),
        ).toEqual({ x: 720, y: 544, w: 800, h: 570 });
    });
});
