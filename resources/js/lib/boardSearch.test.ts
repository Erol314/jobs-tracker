import { describe, expect, it } from 'vite-plus/test';
import {
    activeClauses,
    clauseValue,
    descriptionTerms,
    highlight,
    matches,
    normalize,
    parse,
    search,
    serverQuery,
    setClause,
    suggest,
    toggleClause,
} from './boardSearch';
import type { SearchCard } from './boardSearch';

const card = (over: Partial<SearchCard> = {}): SearchCard => ({
    title: 'Senior Data Engineer',
    company: 'Acme GmbH',
    location: 'Belgrade, Serbia',
    source: 'himalayas',
    stage: 'inbox',
    eligibility: 'eligible',
    fit_score: 75,
    remote_policy_type: 'remote_worldwide',
    assessment_status: 'done',
    days_in_stage: 3,
    posting_closed: false,
    reply: null,
    priority: false,
    outside_hours: false,
    ...over,
});
const hit = (q: string, c = card()) => matches(c, activeClauses(q));

describe('normalize', () => {
    it('drops case, accents and punctuation', () => {
        expect(normalize('  Zürich-Tech, GmbH ')).toBe('zurich tech gmbh');
        expect(normalize('C++ / C#')).toBe('c++ c#');
    });
});

describe('parse', () => {
    it('splits words, keys, quotes and negation', () => {
        expect(
            parse('acme company:"red hat" -source:arbeitnow fit:>70'),
        ).toEqual([
            { key: '', value: 'acme', negate: false, raw: 'acme' },
            {
                key: 'company',
                value: 'red hat',
                negate: false,
                raw: 'company:"red hat"',
            },
            {
                key: 'source',
                value: 'arbeitnow',
                negate: true,
                raw: '-source:arbeitnow',
            },
            { key: 'fit', value: '>70', negate: false, raw: 'fit:>70' },
        ]);
    });

    it('treats unknown keys as words and accepts aliases', () => {
        expect(parse('note:x')[0]).toMatchObject({ key: '', value: 'note:x' });
        expect(parse('eligibility:likely')[0]).toMatchObject({ key: 'elig' });
    });

    it('ignores half-typed clauses', () => {
        expect(activeClauses('source: -')).toEqual([]);
        expect(hit('fit:>')).toBe(true);
    });
});

describe('matching', () => {
    it('finds plain words in company, title and location', () => {
        expect(hit('acme')).toBe(true);
        expect(hit('data eng')).toBe(true);
        expect(hit('belgrade')).toBe(true);
        expect(hit('acme python')).toBe(false);
        expect(hit('zurich', card({ company: 'Zürich Labs' }))).toBe(true);
    });

    it('limits keys to their field', () => {
        expect(hit('company:acme')).toBe(true);
        expect(hit('company:engineer')).toBe(false);
        expect(hit('title:engineer')).toBe(true);
    });

    it('matches enum values on their start', () => {
        expect(hit('source:hima')).toBe(true);
        expect(
            hit('elig:eligible', card({ eligibility: 'not_eligible' })),
        ).toBe(false);
        expect(hit('elig:not', card({ eligibility: 'not_eligible' }))).toBe(
            true,
        );
        expect(hit('remote:world')).toBe(true);
        expect(hit('stage:interv', card({ stage: 'interviewing' }))).toBe(true);
    });

    it('compares numbers', () => {
        expect(hit('fit:>70')).toBe(true);
        expect(hit('fit:>75')).toBe(false);
        expect(hit('fit:>=75')).toBe(true);
        expect(hit('fit:70..80')).toBe(true);
        expect(hit('fit:>10', card({ fit_score: null }))).toBe(false);
        expect(hit('age:<7')).toBe(true);
    });

    it('checks flags', () => {
        expect(hit('is:priority')).toBe(false);
        expect(hit('is:prio', card({ priority: true }))).toBe(true);
        expect(
            hit('is:unassessed', card({ assessment_status: 'queued' })),
        ).toBe(true);
        expect(hit('has:reply', card({ reply: 'waiting' }))).toBe(true);
        expect(hit('has:review', card({ reply: 'waiting' }))).toBe(false);
    });

    it('negates', () => {
        expect(hit('-acme')).toBe(false);
        expect(hit('-source:arbeitnow')).toBe(true);
    });
});

describe('search', () => {
    const cards = [
        card({ id: 1, company: 'Himalayas Inc' }),
        card({ company: 'Lava Labs' }),
    ];

    it('forgives typos only when nothing matches exactly', () => {
        expect(search(cards, activeClauses('hiamlayas'))).toMatchObject({
            cards: [cards[0]],
            fuzzy: true,
        });
        expect(search(cards, activeClauses('lava'))).toEqual({
            cards: [cards[1]],
            fuzzy: false,
        });
        expect(search(cards, activeClauses('java')).cards).toEqual([cards[1]]);
        expect(search(cards, activeClauses('kotlin')).cards).toEqual([]);
    });

    it('does not go fuzzy for filters without words', () => {
        expect(search(cards, activeClauses('fit:>90'))).toEqual({
            cards: [],
            fuzzy: false,
        });
    });
});

describe('description search on the server', () => {
    const kube = card({ id: 1, title: 'Backend Developer', fit_score: 80 });
    const other = card({ id: 2, title: 'Frontend Developer', fit_score: 40 });
    const hits = new Set([1]);

    it('sends positive plain words of 3+ characters, phrases quoted', () => {
        expect(
            serverQuery(
                activeClauses(
                    'kubernetes go "event sourcing" -java fit:>50 c++',
                ),
            ),
        ).toBe('kubernetes "event sourcing" c++');
        expect(serverQuery(activeClauses('go company:acme'))).toBe('');
    });

    it('counts a server hit as matching its words', () => {
        const clauses = activeClauses('kubernetes');
        expect(matches(kube, clauses)).toBe(false);
        expect(matches(kube, clauses, false, hits)).toBe(true);
        expect(matches(other, clauses, false, hits)).toBe(false);
    });

    it('still checks the other clauses itself', () => {
        expect(
            matches(kube, activeClauses('kubernetes fit:>90'), false, hits),
        ).toBe(false);
        expect(
            matches(kube, activeClauses('kubernetes -backend'), false, hits),
        ).toBe(false);
        expect(
            matches(
                kube,
                activeClauses('kubernetes company:globex'),
                false,
                hits,
            ),
        ).toBe(false);
        expect(matches(kube, activeClauses('kubernetes go'), false, hits)).toBe(
            false,
        );
        expect(
            matches(kube, activeClauses('kubernetes acme'), false, hits),
        ).toBe(true);
    });

    it('asks for a description snippet only when the card does not show the word', () => {
        expect(
            descriptionTerms(kube, activeClauses('kubernetes acme')),
        ).toEqual(['kubernetes', 'acme']);
        expect(
            descriptionTerms(kube, activeClauses('backend acme go')),
        ).toEqual([]);
        expect(descriptionTerms(kube, activeClauses('-kubernetes'))).toEqual(
            [],
        );
    });

    it('does not go fuzzy when the server found something', () => {
        const java = card({ id: 3, title: 'Lava Engineer' });
        expect(
            search([kube, java], activeClauses('java'), new Set([1])),
        ).toEqual({
            cards: [kube],
            fuzzy: false,
        });
    });
});

describe('highlight', () => {
    it('marks matches regardless of accents and case', () => {
        expect(highlight('Zürich Labs', ['zur'])).toEqual([
            { text: 'Zür', hit: true },
            { text: 'ich Labs', hit: false },
        ]);
        expect(highlight('Acme', [])).toEqual([{ text: 'Acme', hit: false }]);
    });
});

describe('editing the query', () => {
    it('sets, replaces and removes a clause', () => {
        expect(setClause('acme', 'source', 'himalayas')).toBe(
            'acme source:himalayas',
        );
        expect(setClause('acme source:x -source:y', 'source', 'z')).toBe(
            'acme -source:y source:z',
        );
        expect(setClause('acme source:x', 'source', null)).toBe('acme');
        expect(setClause('', 'company', 'Red Hat')).toBe('company:"Red Hat"');
        expect(clauseValue('acme fit:>=70', 'fit')).toBe('>=70');
    });

    it('toggles a flag', () => {
        expect(toggleClause('acme', 'is', 'priority')).toBe('acme is:priority');
        expect(toggleClause('acme is:priority', 'is', 'priority')).toBe('acme');
    });
});

describe('suggest', () => {
    const cards = [
        card(),
        card({ company: 'Red Hat', source: 'arbeitnow' }),
        card({ company: 'Red Hat' }),
    ];

    it('lists the keys when empty', () => {
        expect(suggest('', cards).map((s) => s.label)).toContain('source:');
    });

    it('offers keys and companies for a word', () => {
        const s = suggest('acme so', cards);
        expect(s[0]).toMatchObject({
            label: 'source:',
            insert: 'acme source:',
        });
        expect(suggest('red', cards)[0]).toMatchObject({
            label: 'company:Red Hat',
            count: 2,
            insert: 'company:"Red Hat" ',
        });
    });

    it('offers values for a key, most common first', () => {
        expect(suggest('source:', cards).map((s) => s.label)).toEqual([
            'source:himalayas',
            'source:arbeitnow',
        ]);
        expect(suggest('acme -elig:no', cards)[0]?.insert).toBe(
            'acme -elig:not_eligible ',
        );
    });
});
