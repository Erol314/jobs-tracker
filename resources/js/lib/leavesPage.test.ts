import { describe, expect, it } from 'vite-plus/test';
import { leavesPage } from './leavesPage';

describe('leavesPage', () => {
    it('counts a plain link to another page', () => {
        expect(leavesPage({ method: 'get', preserveState: false })).toBe(true);
    });

    it('lets polls and reloads through, which keep the form', () => {
        expect(leavesPage({ method: 'get', preserveState: true })).toBe(false);
        expect(leavesPage({ method: 'get', preserveState: 'errors' })).toBe(
            false,
        );
    });

    it('lets the form submit and other posts through', () => {
        expect(leavesPage({ method: 'put', preserveState: false })).toBe(false);
        expect(leavesPage({ method: 'post', preserveState: true })).toBe(false);
    });
});
