import { describe, expect, it } from 'vitest';
import { readChange } from '@/lib/changeFile';
import { eventOf } from '@/lib/pageApp';

const file = (with_: object = {}) =>
    JSON.stringify({
        format: 'jobs-tracker-script',
        version: 1,
        title: 'Bomb',
        component: null,
        overlay: true,
        css: '',
        js: 'boom()',
        ...with_,
    });

describe('readChange', () => {
    it('takes an empty page for every page', () => {
        const file = {
            format: 'jobs-tracker-script',
            version: 1,
            title: 'x',
            js: 'go()',
            component: '',
        };

        expect(readChange(JSON.stringify(file)).component).toBeNull();
    });

    it('reads a script, and nothing it should not carry', () => {
        expect(readChange(file({ enabled: true, id: 7 }))).toEqual({
            title: 'Bomb',
            component: null,
            overlay: true,
            css: null,
            js: 'boom()',
        });
        expect(readChange(file({ component: 'Board' })).overlay).toBe(false);
        expect(readChange('\uFEFF' + file()).title).toBe('Bomb');
    });

    it.each([
        ['{"a":1}', 'not a script'],
        ['null', 'not a script'],
        ['boom()', 'not a script'],
        [file({ version: 2 }), 'newer'],
        [file({ js: ' ' }), 'not complete'],
        [file({ title: '' }), 'not complete'],
        [file({ component: 5 }), 'not complete'],
        [file({ js: 'a'.repeat(60_001) }), 'too long'],
    ])('says what is wrong with %.40s', (text, why) => {
        expect(() => readChange(text)).toThrow(why);
    });
});

describe('eventOf', () => {
    it('finds what an effect waits for', () => {
        expect(eventOf({ js: "app.on(window, 'clippy-tsar', start);" })).toBe(
            'clippy-tsar',
        );
        expect(eventOf({ js: 'app.on(window,"clippy-a-b",go)' })).toBe(
            'clippy-a-b',
        );
        expect(eventOf({ js: "app.on(window, 'resize', fit);" })).toBeNull();
        expect(eventOf({ js: null })).toBeNull();
    });
});
