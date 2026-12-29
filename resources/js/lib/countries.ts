import type { KeywordOption } from '@/components/KeywordInput.vue';

const names = new Intl.DisplayNames(['en'], { type: 'region' });

// Codes the browser names that are groupings, placeholders or reserved areas (Canary Islands...), not countries.
const notCountries = /^(AA|AC|CP|CQ|DG|EA|EU|EZ|IC|TA|UN|Q[M-Z]|X[A-JL-Z]|ZZ)$/;
// A retired code (YU, CS, UK...) maps to its successor.
const isCurrent = (code: string) =>
    Intl.getCanonicalLocales(`und-${code}`)[0] === `und-${code}`;

/** The country's English name, or the code itself when it isn't one. */
export const countryName = (code: string): string => {
    try {
        return names.of(code.toUpperCase()) ?? code;
    } catch {
        return code;
    }
};

/** Every 2-letter country code the browser can name, sorted by name. */
export const countries: { code: string; name: string }[] = (() => {
    const list = [];
    for (let a = 65; a <= 90; a++) {
        for (let b = 65; b <= 90; b++) {
            const code = String.fromCharCode(a, b);
            const name = countryName(code);
            if (name !== code && !notCountries.test(code) && isCurrent(code)) {
                list.push({ code, name });
            }
        }
    }

    return list.sort((x, y) => x.name.localeCompare(y.name));
})();

/** The region groups the profile accepts besides countries (app/Location/Regions.php). */
export const regionGroups: { code: string; name: string }[] = [
    { code: 'EU', name: 'European Union' },
    { code: 'EEA', name: 'European Economic Area' },
    { code: 'EUROPE', name: 'All of Europe' },
];

/** Options for a KeywordInput that picks codes by name. */
export const codeOptions = (
    list: { code: string; name: string }[],
    group: string,
): KeywordOption[] =>
    list.map(({ code, name }) => ({ keyword: code, note: name, group }));

/** IANA timezone names for a datalist, with UTC first. */
export const timezones: string[] = [
    'UTC',
    ...Intl.supportedValuesOf('timeZone').filter((z) => z !== 'UTC'),
];
