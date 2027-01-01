import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';

// Tests run without a browser: a small stand-in for the tab's location, scroll and storage.
const stored = new Map<string, string>();
const page = {
    location: { pathname: '/', search: '' },
    scrollY: 0,
    addEventListener: () => {},
};
vi.stubGlobal('sessionStorage', {
    getItem: (key: string) => stored.get(key) ?? null,
    setItem: (key: string, value: string) => stored.set(key, value),
});
vi.stubGlobal('window', page);

const { boardReturn, markReturning, rememberBoard, takeReturnSpot } =
    await import('./boardReturn');

const at = (search: string, scrollY = 0) => {
    page.location.search = search;
    page.scrollY = scrollY;
};

describe('boardReturn', () => {
    beforeEach(() => {
        stored.clear();
        at('');
    });

    it('leads to the plain board when no list was remembered', () => {
        expect(boardReturn('/')).toEqual({ url: '/', label: 'Back to board' });
    });

    it('leads back to the board with its search', () => {
        at('?q=laravel');
        rememberBoard(0);

        expect(boardReturn('/')).toEqual({
            url: '/?q=laravel',
            label: 'Back to board',
        });
    });

    it('names the auto-skipped list when the job came from there', () => {
        at('?view=skipped');
        rememberBoard(0);

        expect(boardReturn('/').label).toBe('Back to auto-skipped');
    });

    it('ignores anything that is not a path of this app', () => {
        stored.set('board-return', '{"url":"https://elsewhere.test/"}');
        expect(boardReturn('/').url).toBe('/');
        stored.set('board-return', 'not json');
        expect(boardReturn('/').url).toBe('/');
    });

    it('gives the scroll spot back once, and only after "Back"', () => {
        at('?q=php', 900);
        rememberBoard(300);
        expect(takeReturnSpot()).toBeNull();

        markReturning();
        expect(takeReturnSpot()).toEqual({ url: '/?q=php', x: 300, y: 900 });
        expect(takeReturnSpot()).toBeNull();
    });
});
