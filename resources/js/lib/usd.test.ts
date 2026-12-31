import { describe, expect, it } from 'vite-plus/test';
import { usd } from './usd';

describe('usd', () => {
    it('shows cents', () => {
        expect(usd(0)).toBe('$0.00');
        expect(usd(0.4249)).toBe('$0.42');
        expect(usd(1234.5)).toBe('$1,234.50');
    });

    it('does not round a little spend down to nothing', () => {
        expect(usd(0.0004)).toBe('< $0.01');
    });
});
