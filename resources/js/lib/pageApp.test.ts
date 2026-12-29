import { describe, expect, it } from 'vitest';
import { eventOf, placeOf, runsCode } from '@/lib/pageApp';

describe('runsCode', () => {
    it.each([
        ['onclick', 'go()'],
        ['ONERROR', 'x'],
        ['srcdoc', '<p>'],
        ['href', 'javascript:alert(1)'],
        ['href', ' \n java\tscript:alert(1)'],
        ['xlink:href', 'JavaScript:1'],
        ['formaction', 'javascript:1'],
    ])('takes out %s="%s"', (name, value) => {
        expect(runsCode(name, value)).toBe(true);
    });

    it.each([
        ['class', 'on javascript'],
        ['href', '/jobs/1'],
        ['href', 'https://example.com/?q=javascript:'],
        ['data-on', 'x'],
        ['aria-label', 'Turn it on'],
    ])('leaves %s="%s"', (name, value) => {
        expect(runsCode(name, value)).toBe(false);
    });
});

describe('a saved change', () => {
    it('is started by the event it waits for', () => {
        expect(eventOf({ js: "app.on(window, 'clippy-boom', go)" })).toBe(
            'clippy-boom',
        );
        expect(eventOf({ js: "app.on(document, 'click', go)" })).toBeNull();
        expect(eventOf({ js: null })).toBeNull();
    });

    it('says where it applies', () => {
        expect(placeOf({ component: null })).toBe('on every page');
        expect(placeOf({ component: 'Jobs/Show' })).toBe('on job pages');
        expect(placeOf({ component: 'settings/Claude' })).toBe(
            'on Settings → Claude',
        );
    });
});
