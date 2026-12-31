import { describe, expect, it } from 'vite-plus/test';
import { actionOf, daysBetween, tokens } from './aiActions';

describe('aiActions', () => {
    it('lists every day of a period, across a month end', () => {
        expect(daysBetween('2026-11-29', '2026-12-02')).toEqual([
            '2026-11-29',
            '2026-11-30',
            '2026-12-01',
            '2026-12-02',
        ]);
        expect(daysBetween('2026-12-20', '2026-12-20')).toEqual(['2026-12-20']);
    });

    it('names an action it does not know by its key', () => {
        expect(actionOf('check').label).toBe('Job checks');
        expect(actionOf('clippy').label).toBe('clippy');
    });

    it('writes token counts short', () => {
        expect(tokens(950)).toBe('950');
        expect(tokens(1_234_567)).toBe('1.2M');
    });
});
