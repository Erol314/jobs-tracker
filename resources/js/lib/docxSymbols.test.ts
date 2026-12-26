import { describe, expect, it } from 'vite-plus/test';
import { fixSymbols } from './docxSymbols';

describe('fixSymbols', () => {
    it("turns Word's Symbol and Wingdings bullets into Unicode", () => {
        expect(fixSymbols('\uF0B7')).toBe('•');
        expect(fixSymbols('\uF0A7 \uF0D8 \uF0FC')).toBe('▪ ➢ ✓');
    });

    it('makes an unknown private-use character a plain bullet and leaves other text alone', () => {
        expect(fixSymbols('\uF0C4')).toBe('•');
        expect(fixSymbols('o – Čačak ✓')).toBe('o – Čačak ✓');
    });
});
