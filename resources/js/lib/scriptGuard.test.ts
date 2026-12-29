import { describe, expect, it } from 'vitest';
import type { Note } from '@/lib/scriptGuard';
import { judge } from '@/lib/scriptGuard';

const NOW = 100_000;
const note = (over: Partial<Note> = {}): Note => ({
    at: NOW - 20_000,
    load: 'old',
    now: null,
    scripts: [
        { id: 1, title: 'one' },
        { id: 2, title: 'two' },
    ],
    ...over,
});

describe('judge', () => {
    it('blames the script that never handed control back', () => {
        const found = judge([note({ now: 2 })], 'new', NOW);

        expect(found.guilty).toEqual([{ id: 2, title: 'two' }]);
        expect(found.wait).toBe(0);
    });

    it('blames every script that had just started when the page froze later', () => {
        expect(judge([note()], 'new', NOW).guilty.map((s) => s.id)).toEqual([
            1, 2,
        ]);
    });

    it('waits for a page that is only starting', () => {
        const found = judge([note({ at: NOW - 1000, now: 1 })], 'new', NOW);

        expect(found.guilty).toEqual([]);
        expect(found.unclear).toEqual([1, 2]);
        expect(found.wait).toBe(7000);
    });

    it('trusts the other windows of the same desktop: they share one thread', () => {
        const same = note({ at: NOW - 1000, now: 1, load: 'new' });

        expect(judge([same], 'new', NOW)).toEqual({
            guilty: [],
            unclear: [],
            wait: 0,
        });
    });

    it('names a script once, however many pages it froze', () => {
        const two = [note({ now: 1 }), note({ now: 1 })];

        expect(judge(two, 'new', NOW).guilty).toHaveLength(1);
    });
});
