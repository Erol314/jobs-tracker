import { describe, expect, it } from 'vitest';
import type { Readable } from '@/lib/pageText';
import { textOf } from '@/lib/pageText';

type Extra = Partial<Readable> & { attributes?: Record<string, string> };

const el = (
    tagName: string,
    { attributes = {}, ...extra }: Extra = {},
    ...children: (Readable | string)[]
): Readable => ({
    nodeType: 1,
    nodeValue: null,
    tagName,
    getAttribute: (name) => attributes[name] ?? null,
    childNodes: children.map((c) =>
        typeof c === 'string'
            ? { nodeType: 3, nodeValue: c, childNodes: [] }
            : c,
    ),
    ...extra,
});

describe('textOf', () => {
    it('reads the words of a form and what its fields are', () => {
        const page = el(
            'MAIN',
            {},
            el('H1', {}, 'Job  profile'),
            el('LABEL', {}, 'Commute ', el('SPAN', {}, 'in km')),
            el('INPUT', {
                type: 'number',
                value: '30',
                required: true,
                attributes: { placeholder: '50' },
            }),
            el('P', {}, 'How far you would travel.'),
            el(
                'LABEL',
                {},
                el('INPUT', { type: 'checkbox', checked: true }),
                'Remote',
            ),
            el('SELECT', {
                options: [
                    { text: 'Employee', selected: false },
                    { text: 'Contractor', selected: true },
                ],
            }),
        );

        expect(textOf(page)).toBe(
            [
                'Job profile',
                'Commute in km',
                '[number field: filled, required, example “50”]',
                'How far you would travel.',
                '[x] Remote',
                '[choice: Contractor, of: Employee, Contractor]',
            ].join('\n'),
        );
    });

    it('names buttons, with their state and hint', () => {
        const page = el(
            'DIV',
            {},
            el(
                'BUTTON',
                { attributes: { 'aria-label': 'Pin', title: 'Keeps it open' } },
                el('svg'),
            ),
            el('BUTTON', { attributes: { 'aria-pressed': 'true' } }, 'Dark'),
            el('SPAN', { attributes: { 'data-hint': 'Out of 100' } }, 'Fit 72'),
        );

        expect(textOf(page)).toBe(
            '[button: Pin] (hint: Keeps it open) [button: Dark: on] Fit 72 (hint: Out of 100)',
        );
    });

    it('never reads what was typed, private parts, or what cannot be seen', () => {
        const typed = (type: string) =>
            el('INPUT', { type, value: 'sk-secret' });
        const page = el(
            'MAIN',
            {},
            typed('password'),
            typed('text'), // where a password is shown
            el('TEXTAREA', { type: 'textarea', value: 'sk-secret' }),
            typed('hidden'),
            el('DIV', { attributes: { 'data-private': '' } }, 'sk-secret'),
            el('P', { checkVisibility: () => false }, 'sk-secret'),
            el('DIV', { attributes: { 'data-slot': 'clippy' } }, 'sk-secret'),
        );

        expect(textOf(page)).toBe(
            '[password field: filled]\n[text field: filled]\n[text field: filled]',
        );
    });

    it('shortens a long text before it leaves out the rest of the page', () => {
        const page = el(
            'MAIN',
            {},
            el('P', {}, 'long '.repeat(5000)),
            el('P', {}, 'Last line'),
        );

        const text = textOf(page);
        expect(text.length).toBeLessThan(10_001);
        expect(text.endsWith('…\nLast line')).toBe(true);
    });
});
