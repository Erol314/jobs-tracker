import { describe, expect, it } from 'vite-plus/test';
import { mergedBranches, pageBranch, parseKeep, toTrash } from './prune.mjs';

describe('parseKeep', () => {
    it('defaults to 15 when unset or empty', () => {
        expect(parseKeep(undefined)).toBe(15);
        expect(parseKeep('')).toBe(15);
    });

    it('takes a whole number, 0 included', () => {
        expect(parseKeep('25')).toBe(25);
        expect(parseKeep('0')).toBe(0);
    });

    it('refuses anything else', () => {
        expect(parseKeep('abc')).toBeNull();
        expect(parseKeep('-1')).toBeNull();
        expect(parseKeep('2.5')).toBeNull();
    });
});

describe('mergedBranches', () => {
    it('lists merged branches, minus those with an open PR', () => {
        const merged = mergedBranches([
            { headRefName: 'feat/a', state: 'MERGED' },
            { headRefName: 'feat/b', state: 'MERGED' },
            { headRefName: 'feat/b', state: 'OPEN' },
            { headRefName: 'feat/c', state: 'OPEN' },
            { headRefName: 'feat/d', state: 'CLOSED' },
        ]);
        expect([...merged]).toEqual(['feat/a']);
    });
});

describe('pageBranch', () => {
    it("takes the branch after.json's ref was shot on", () => {
        expect(pageBranch({}, { ref: 'feat/a 1234567' })).toBe('feat/a');
        expect(
            pageBranch({}, { ref: 'feat/a 1234567 + uncommitted changes' }),
        ).toBe('feat/a');
    });

    it("prefers the spec's branch", () => {
        expect(pageBranch({ branch: 'feat/x' }, { ref: 'feat/a 1' })).toBe(
            'feat/x',
        );
    });

    it('knows none for a detached HEAD or a page without after.json', () => {
        expect(pageBranch({}, { ref: 'HEAD 1234567' })).toBeNull();
        expect(pageBranch({}, null)).toBeNull();
    });
});

describe('toTrash', () => {
    const merged = new Set(['m1', 'm2', 'm3', 'm4']);
    const page = (name, branch, changed) => ({ name, branch, changed });
    const pages = [
        page('old', 'm1', 1),
        page('open', 'feat/open', 2),
        page('newest', 'm2', 9),
        page('unknown', null, 3),
        page('middle', 'm3', 5),
        page('older', 'm4', 4),
    ];
    const names = (list) => list.map((p) => p.name);

    it('keeps every unmerged page and fills the rest with the newest merged ones', () => {
        // 2 unmerged + 2 newest merged = 4
        expect(names(toTrash(pages, merged, 4))).toEqual(['older', 'old']);
    });

    it('trashes every merged page when the unmerged ones fill the limit', () => {
        expect(names(toTrash(pages, merged, 2))).toEqual([
            'newest',
            'middle',
            'older',
            'old',
        ]);
        expect(names(toTrash(pages, merged, 1))).toHaveLength(4);
    });

    it('trashes nothing under the limit, or when turned off', () => {
        expect(toTrash(pages, merged, 6)).toEqual([]);
        expect(toTrash(pages, merged, 0)).toEqual([]);
    });
});
