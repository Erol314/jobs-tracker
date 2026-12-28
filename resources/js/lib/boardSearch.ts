/**
 * Board search. A query like `acme fit:>70 -source:arbeitnow` is split into clauses, and a card is shown
 * only when it passes all of them. Plain words search company, title and location, forgiving one typo;
 * `key:value` clauses check one criterion. Pure functions without Vue, so they are easy to test.
 *
 * Plain words of 3+ characters are also looked up in job descriptions on the server (GET /board/search, see
 * serverTerms()); the jobs it returns count as matching those words.
 *
 * To add a criterion: add its key to KEYS (with a hint), and a case to clauseMatches().
 */

export type SearchCard = {
    id?: number;
    title: string | null;
    company: string | null;
    location?: string | null;
    source?: string | null;
    stage: string;
    eligibility: string | null;
    fit_score: number | null;
    remote_policy_type: string | null;
    assessment_status: string | null;
    days_in_stage: number;
    posting_closed: boolean;
    reply?: 'waiting' | 'review' | null;
    priority?: boolean;
    outside_hours?: boolean;
};

/** One part of the query. `key` is '' for plain words; `raw` is the text it came from. */
export type Clause = {
    key: string;
    value: string;
    negate: boolean;
    raw: string;
};

/** The `key:` words the search understands, with the hint shown while typing. */
export const KEYS: Record<string, string> = {
    company: 'company name',
    title: 'job title',
    location: 'location text',
    source: 'job board, e.g. source:himalayas',
    stage: 'lane, e.g. stage:applied',
    elig: 'eligibility, e.g. elig:eligible',
    remote: 'remote policy, e.g. remote:worldwide',
    fit: 'fit score, e.g. fit:>70 or fit:50..80',
    age: 'days in the lane, e.g. age:>14',
    is: 'priority, closed, unassessed or outside (hours)',
    has: 'reply, review or waiting',
};
const ALIASES: Record<string, string> = { eligibility: 'elig' };

const FLAGS: Record<string, (c: SearchCard) => boolean> = {
    priority: (c) => !!c.priority,
    closed: (c) => c.posting_closed,
    unassessed: (c) => c.assessment_status !== 'done',
    outside: (c) => !!c.outside_hours,
};
const HAS: Record<string, (c: SearchCard) => boolean> = {
    reply: (c) => !!c.reply,
    review: (c) => c.reply === 'review',
    waiting: (c) => c.reply === 'waiting',
};

const NON_WORD = /[^\p{L}\p{N}+#]/u;

/** Lower case, no accents, punctuation as spaces: "Zürich-Tech GmbH" → "zurich tech gmbh". */
export function normalize(s: string): string {
    return s
        .normalize('NFD')
        .replace(/\p{M}/gu, '')
        .toLowerCase()
        .replace(new RegExp(NON_WORD.source + '+', 'gu'), ' ')
        .trim();
}

const TOKEN = /(-)?(?:([a-z]+):)?(?:"([^"]*)"?|(\S*))/gi;

export function parse(query: string): Clause[] {
    const clauses: Clause[] = [];
    for (const m of query.matchAll(TOKEN)) {
        if (!m[0]) continue;
        const rawKey = m[2]?.toLowerCase();
        const key = rawKey ? (ALIASES[rawKey] ?? rawKey) : '';
        const value = m[3] ?? m[4] ?? '';
        if (key && !(key in KEYS)) {
            // Not a key we know ("c++:" or "note:"): search the whole thing as words.
            clauses.push({
                key: '',
                value: m[0].replace(/^-/, ''),
                negate: !!m[1],
                raw: m[0],
            });
        } else {
            clauses.push({ key, value, negate: !!m[1], raw: m[0] });
        }
    }

    return clauses;
}

/** Clauses that filter anything: a half-typed `source:` or a lone `-` does not. */
export function activeClauses(query: string): Clause[] {
    return parse(query).filter(
        (c) => normalize(c.value) !== '' || /^[<>=]|\d/.test(c.value),
    );
}

/** Optimal string alignment distance: edits, where swapping two neighbours counts as one. */
function distance(a: string, b: string): number {
    // d[i][j]: the distance between the first i letters of a and the first j of b. Row 0 and column 0 are
    // filled first, the rest row by row, so every cell is read only after it was written.
    const d = Array.from({ length: a.length + 1 }, (_, i) =>
        Array.from({ length: b.length + 1 }, (_, j) => (i === 0 ? j : i)),
    );
    const cell = (i: number, j: number): number => {
        const value = d[i]?.[j];
        if (value === undefined) throw new Error(`No cell ${i},${j}`);

        return value;
    };
    for (const [i, row] of d.entries()) {
        for (let j = 1; i > 0 && j <= b.length; j++) {
            const cost = a[i - 1] === b[j - 1] ? 0 : 1;
            row[j] = Math.min(
                cell(i - 1, j) + 1,
                cell(i, j - 1) + 1,
                cell(i - 1, j - 1) + cost,
            );
            if (
                i > 1 &&
                j > 1 &&
                a[i - 1] === b[j - 2] &&
                a[i - 2] === b[j - 1]
            ) {
                row[j] = Math.min(cell(i, j), cell(i - 2, j - 2) + 1);
            }
        }
    }

    return cell(a.length, b.length);
}

/**
 * Does the normalized text contain the value? With `fuzzy`, a word of 4+ letters may also be one typo away
 * (two from 8 letters) from the start of a word in the text: "hiamlayas" finds "himalayas", "enginer"
 * finds "engineer". Values of several words must appear as they are.
 */
export function textMatches(
    text: string,
    value: string,
    fuzzy = false,
): boolean {
    const v = normalize(value);
    if (v === '' || text.includes(v)) return true;
    if (!fuzzy || v.includes(' ') || v.length < 4) return false;
    const max = v.length >= 8 ? 2 : 1;

    return text.split(' ').some((word) => {
        for (const len of [v.length - 1, v.length, v.length + 1]) {
            if (
                len <= word.length + 1 &&
                distance(v, word.slice(0, len)) <= max
            )
                return true;
        }

        return false;
    });
}

/** Enum values match on their start, also without a leading "remote ": remote:world → remote_worldwide. */
function enumMatches(field: string | null | undefined, value: string): boolean {
    if (!field) return false;
    const f = normalize(field);
    const v = normalize(value);

    return f.startsWith(v) || f.replace(/^remote /, '').startsWith(v);
}

/** `>70`, `>=70`, `<30`, `70`, `50..80`; null when the value is not (yet) a number test. */
function numberTest(value: string): ((n: number) => boolean) | null {
    const range = value.match(/^(\d+)\.\.(\d+)$/);
    if (range) return (n) => n >= Number(range[1]) && n <= Number(range[2]);
    const m = value.match(/^(>=|<=|>|<|=)?(\d+)$/);
    if (!m) return null;
    const x = Number(m[2]);

    return {
        '>': (n: number) => n > x,
        '>=': (n: number) => n >= x,
        '<': (n: number) => n < x,
        '<=': (n: number) => n <= x,
        '=': (n: number) => n === x,
    }[m[1] ?? '=']!;
}

/** A word matching the start of one of the names: is:prio → priority. */
function pick<T>(table: Record<string, T>, value: string): T | undefined {
    const v = normalize(value);
    const name = Object.keys(table).find((k) => k.startsWith(v));

    return name ? table[name] : undefined;
}

function clauseMatches(card: SearchCard, c: Clause, fuzzy: boolean): boolean {
    const text = (s: string | null | undefined) => normalize(s ?? '');
    switch (c.key) {
        case '':
            return textMatches(
                [card.company, card.title, card.location].map(text).join(' | '),
                c.value,
                fuzzy,
            );
        case 'company':
            return textMatches(text(card.company), c.value, fuzzy);
        case 'title':
            return textMatches(text(card.title), c.value, fuzzy);
        case 'location':
            return textMatches(text(card.location), c.value, fuzzy);
        case 'source':
            return enumMatches(card.source, c.value);
        case 'stage':
            return enumMatches(card.stage, c.value);
        case 'elig':
            return enumMatches(card.eligibility, c.value);
        case 'remote':
            return enumMatches(card.remote_policy_type, c.value);
        case 'fit':
        case 'age': {
            const test = numberTest(c.value);
            const n = c.key === 'fit' ? card.fit_score : card.days_in_stage;
            if (!test) return true; // half-typed, like "fit:>"

            return n !== null && test(n);
        }
        case 'is':
            return pick(FLAGS, c.value)?.(card) ?? true;
        case 'has':
            return pick(HAS, c.value)?.(card) ?? true;
        default:
            return true;
    }
}

/** The server's trigram index cannot find shorter words. */
export const SERVER_MIN_LENGTH = 3;

/** Plain words the server also looks up in descriptions. Negated words and `key:value` clauses stay local. */
const isServerTerm = (c: Clause) =>
    c.key === '' && !c.negate && c.value.trim().length >= SERVER_MIN_LENGTH;

/** The words to send to GET /board/search, as its ?q=; '' when there are none. */
export function serverQuery(clauses: Clause[]): string {
    return clauses
        .filter(isServerTerm)
        .map((c) => quote(c.value.trim()))
        .join(' ');
}

/**
 * `hits` are the ids the server returned for serverQuery(): such a job has every one of those words somewhere,
 * description included, so they match it; the other clauses are still checked here.
 */
export function matches(
    card: SearchCard,
    clauses: Clause[],
    fuzzy = false,
    hits?: ReadonlySet<number>,
): boolean {
    const hit = card.id !== undefined && !!hits?.has(card.id);

    // A negated word is never fuzzy: "-acme" must not also hide "acne".
    return clauses.every(
        (c) =>
            (hit && isServerTerm(c)) ||
            clauseMatches(card, c, fuzzy && !c.negate) !== c.negate,
    );
}

/**
 * The cards that pass. Typos are forgiven only when nothing matches exactly, so "java" never also
 * finds "lava" while a real Java job is on the board. `fuzzy` says the result came from that fallback.
 */
export function search<T extends SearchCard>(
    cards: T[],
    clauses: Clause[],
    hits?: ReadonlySet<number>,
): { cards: T[]; fuzzy: boolean } {
    const exact = cards.filter((c) => matches(c, clauses, false, hits));
    if (
        exact.length > 0 ||
        !clauses.some((c) =>
            ['', 'company', 'title', 'location'].includes(c.key),
        )
    ) {
        return { cards: exact, fuzzy: false };
    }

    return {
        cards: cards.filter((c) => matches(c, clauses, true, hits)),
        fuzzy: true,
    };
}

/**
 * The words to mark in a snippet of the card's description, when the card needs one: when a word the server
 * found is not in its title, company or location, so the card would not show why it matched. Else [].
 */
export function descriptionTerms(
    card: Pick<SearchCard, 'title' | 'company' | 'location'>,
    clauses: Clause[],
): string[] {
    const local = [card.company, card.title, card.location]
        .map((s) => normalize(s ?? ''))
        .join(' | ');
    const terms = clauses.filter(isServerTerm).map((c) => c.value);

    return terms.some((t) => !textMatches(local, t)) ? terms : [];
}

/** The words to mark in a card's company or title. */
export function highlightTerms(
    clauses: Clause[],
    field: 'company' | 'title',
): string[] {
    return clauses
        .filter((c) => !c.negate && (c.key === '' || c.key === field))
        .map((c) => c.value);
}

export type Segment = { text: string; hit: boolean };

/** Splits text into marked and unmarked parts, matching the terms without regard to case or accents. */
export function highlight(text: string, terms: string[]): Segment[] {
    // norm[i] came from text[from[i]] .. text[to[i]]
    let norm = '';
    const from: number[] = [];
    const to: number[] = [];
    for (let i = 0; i < text.length;) {
        const ch = String.fromCodePoint(text.codePointAt(i)!);
        let n = ch.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
        if (NON_WORD.test(n)) n = ' ';
        for (const c of n) {
            norm += c;
            from.push(i);
            to.push(i + ch.length);
        }
        i += ch.length;
    }

    const hit: boolean[] = Array.from({ length: text.length }, () => false);
    for (const term of terms.map(normalize).filter(Boolean)) {
        for (
            let at = norm.indexOf(term);
            at !== -1;
            at = norm.indexOf(term, at + 1)
        ) {
            // Both exist: from and to have one entry per letter of norm, and the term ends inside it.
            const start = from[at];
            const end = to[at + term.length - 1];
            if (start !== undefined && end !== undefined) {
                hit.fill(true, start, end);
            }
        }
    }

    const segments: Segment[] = [];
    hit.forEach((isHit, i) => {
        const last = segments.at(-1);
        if (last && last.hit === isHit) last.text += text.charAt(i);
        else segments.push({ text: text.charAt(i), hit: isHit });
    });

    return segments;
}

/** Replaces the (positive) clauses for a key with one for this value; null only removes them. */
export function setClause(
    query: string,
    key: string,
    value: string | null,
): string {
    const kept = parse(query).filter((c) => c.key !== key || c.negate);
    const parts = kept.map((c) => c.raw);
    if (value !== null) parts.push(`${key}:${quote(value)}`);

    return parts.join(' ');
}

/** Adds the clause, or removes it when it is already there: for on/off chips like is:priority. */
export function toggleClause(
    query: string,
    key: string,
    value: string,
): string {
    const clauses = parse(query);
    const found = (c: Clause) =>
        c.key === key && !c.negate && normalize(c.value) === normalize(value);
    if (clauses.some(found)) {
        return clauses
            .filter((c) => !found(c))
            .map((c) => c.raw)
            .join(' ');
    }

    return [...clauses.map((c) => c.raw), `${key}:${quote(value)}`].join(' ');
}

/** The value of the first positive clause for a key. */
export function clauseValue(query: string, key: string): string | null {
    return parse(query).find((c) => c.key === key && !c.negate)?.value ?? null;
}

export function hasClause(query: string, key: string, value: string): boolean {
    return parse(query).some(
        (c) =>
            c.key === key &&
            !c.negate &&
            normalize(c.value) === normalize(value),
    );
}

const quote = (v: string) => (/\s/.test(v) ? `"${v}"` : v);

export type Suggestion = {
    label: string;
    hint?: string;
    count?: number;
    insert: string;
};

/** Where the word being typed starts: after the last space that is not inside quotes. */
function currentWordStart(query: string): number {
    let start = 0;
    let quoted = false;
    for (let i = 0; i < query.length; i++) {
        const ch = query.charAt(i);
        if (ch === '"') quoted = !quoted;
        else if (!quoted && /\s/.test(ch)) start = i + 1;
    }

    return start;
}

const FIXED_VALUES: Record<string, string[]> = {
    stage: ['inbox', 'to_apply', 'applied', 'interviewing', 'offer', 'closed'],
    elig: ['eligible', 'likely', 'unclear', 'not_eligible'],
    fit: ['>=50', '>=60', '>=70', '>=80'],
    age: ['>7', '>14', '>30'],
    is: Object.keys(FLAGS),
    has: Object.keys(HAS),
};
const CARD_VALUES: Record<
    string,
    (c: SearchCard) => string | null | undefined
> = {
    company: (c) => c.company,
    location: (c) => c.location,
    source: (c) => c.source,
    remote: (c) => c.remote_policy_type,
};

/** Distinct values of a field over the cards, most common first. */
export function valueCounts(
    cards: SearchCard[],
    get: (c: SearchCard) => string | null | undefined,
) {
    const counts = new Map<string, number>();
    for (const c of cards) {
        const v = get(c);
        if (v) counts.set(v, (counts.get(v) ?? 0) + 1);
    }

    return [...counts].sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0]));
}

/** What to offer for the word being typed, and the query each choice turns into. */
export function suggest(
    query: string,
    cards: SearchCard[],
    limit = 8,
): Suggestion[] {
    const start = currentWordStart(query);
    const before = query.slice(0, start);
    const word = query.slice(start);
    const m = word.match(/^(-?)([a-z]+):"?(.*)$/i);
    const [, neg = '', name = '', partial = ''] = m ?? [];
    const key = m ? (ALIASES[name.toLowerCase()] ?? name.toLowerCase()) : '';

    if (m && key in KEYS) {
        const values: [string, number?][] = CARD_VALUES[key]
            ? valueCounts(cards, CARD_VALUES[key])
            : (FIXED_VALUES[key] ?? []).map((v) => [v]);
        const p = normalize(partial);

        return values
            .filter(([v]) => normalize(v).includes(p) && v !== partial)
            .slice(0, limit)
            .map(([v, count]) => ({
                label: `${key}:${v}`,
                count,
                insert: `${before}${neg}${key}:${quote(v)} `,
            }));
    }

    if (query.trim() === '') {
        return Object.entries(KEYS).map(([k, hint]) => ({
            label: `${k}:`,
            hint,
            insert: `${k}:`,
        }));
    }

    const w = normalize(word);
    if (w === '') return [];
    const keys = Object.entries(KEYS)
        .filter(([k]) => k.startsWith(w) && k !== w)
        .map(([k, hint]) => ({
            label: `${k}:`,
            hint,
            insert: `${before}${k}:`,
        }));
    const companies = valueCounts(cards, (c) => c.company)
        .filter(([name]) => textMatches(normalize(name), word, true))
        .map(([name, count]) => ({
            label: `company:${name}`,
            count,
            insert: `${before}${word.startsWith('-') ? '-' : ''}company:${quote(name)} `,
        }));

    return [...keys, ...companies].slice(0, limit);
}
