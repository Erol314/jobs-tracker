import { describe, expect, it } from 'vite-plus/test';
import { splitTyped } from './splitTyped';

describe('splitTyped', () => {
    it('finishes a keyword at a typed comma', () => {
        expect(splitTyped('php,')).toEqual({ done: ['php'], rest: '' });
    });

    it('keeps every pasted keyword: the finished ones and the last', () => {
        expect(splitTyped('php, laravel, vue')).toEqual({
            done: ['php', 'laravel'],
            rest: 'vue',
        });
    });

    it('skips empty parts', () => {
        expect(splitTyped('php,, ,laravel')).toEqual({
            done: ['php'],
            rest: 'laravel',
        });
    });

    it('leaves text without a comma in the input', () => {
        expect(splitTyped('lara')).toEqual({ done: [], rest: 'lara' });
    });
});
