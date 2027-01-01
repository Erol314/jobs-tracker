import { describe, expect, it } from 'vite-plus/test';
import { withThemes } from './feature.mjs';

const known = {
    win95: { label: 'Windows 95', modes: ['light'] },
    synthwave: { label: 'Synthwave', modes: ['dark'] },
};
const shot = { name: 'board', title: 'Board', url: '/board' };

describe('withThemes', () => {
    it('shoots each shot once per theme, named and titled after it', () => {
        expect(withThemes([shot], ['win95'], known)).toEqual([
            {
                ...shot,
                name: 'board-win95',
                title: 'Board, Windows 95',
                theme: 'win95',
                mode: 'light',
            },
        ]);
    });

    it("takes a theme's first look when it has none in the shot's mode", () => {
        expect(withThemes([shot], ['synthwave'], known)[0].mode).toBe('dark');
    });

    it("'default' is the app's own look, no theme set", () => {
        expect(withThemes([shot], ['default'], known)).toEqual([
            { ...shot, name: 'board-default', title: 'Board, default look' },
        ]);
    });

    it("'all' is the app's own look and every theme", () => {
        expect(withThemes([shot], 'all', known).map((s) => s.name)).toEqual([
            'board-default',
            'board-win95',
            'board-synthwave',
        ]);
    });

    it('refuses a theme the app does not have', () => {
        expect(() => withThemes([shot], ['vaporwave'], known)).toThrow(
            /Unknown theme "vaporwave"/,
        );
    });
});
