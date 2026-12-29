import { describe, expect, it } from 'vitest';
import type { Situation } from '@/lib/clippyMoods';
import { FACES, gazeOf, moodFor } from '@/lib/clippyMoods';

const now = (parts: Partial<Situation> = {}): Situation => ({
    feeling: null,
    held: false,
    fast: false,
    alarmed: false,
    paused: false,
    answer: null,
    typing: false,
    trouble: false,
    near: false,
    still: 0,
    ...parts,
});

describe("Clippy's moods", () => {
    it('follows what happens', () => {
        expect(moodFor(now())).toBe('calm');
        expect(moodFor(now({ near: true }))).toBe('curious');
        expect(moodFor(now({ typing: true, near: true }))).toBe('listening');
        expect(moodFor(now({ answer: 'thinking', typing: true }))).toBe(
            'thinking',
        );
        expect(moodFor(now({ answer: 'working' }))).toBe('working');
        expect(moodFor(now({ feeling: 'happy' }))).toBe('happy');
        expect(moodFor(now({ trouble: true }))).toBe('worried');
    });

    it('sleeps while AI use is paused or nobody is there', () => {
        expect(moodFor(now({ paused: true }))).toBe('asleep');
        expect(moodFor(now({ paused: true, near: true }))).toBe('sleepy');
        expect(moodFor(now({ still: 100 }))).toBe('sleepy');
        expect(moodFor(now({ still: 200 }))).toBe('asleep');
        expect(moodFor(now({ still: 200, near: true }))).toBe('curious');
    });

    it('cares most about being dragged', () => {
        expect(moodFor(now({ held: true, answer: 'thinking' }))).toBe('held');
        expect(moodFor(now({ held: true, fast: true }))).toBe('scared');
        expect(moodFor(now({ held: true, fast: true, feeling: 'dizzy' }))).toBe(
            'dizzy',
        );
    });

    it('has a face of its own for every mood', () => {
        const faces = Object.values(FACES).map((f) => JSON.stringify(f));
        expect(new Set(faces).size).toBe(faces.length);
    });

    it('keeps his pupils inside his eyes', () => {
        for (let s = 0; s < 20; s += 0.05) {
            for (const mood of [
                'thinking',
                'working',
                'sad',
                'proud',
            ] as const) {
                for (const n of gazeOf(mood, s)!) {
                    expect(Math.abs(n)).toBeLessThanOrEqual(1.01);
                }
            }
        }
    });
});
