import { describe, expect, it } from 'vite-plus/test';
import { countries, countryName, regionGroups, timezones } from './countries';

describe('countries', () => {
    it('names a code, and leaves an unknown one as it is', () => {
        expect(countryName('rs')).toBe('Serbia');
        expect(countryName('XK')).toBe('Kosovo');
        expect(countryName('EUROPE')).toBe('EUROPE');
    });

    it('lists countries only, sorted by name', () => {
        const codes = countries.map((c) => c.code);
        expect(codes).toContain('RS');
        expect(codes).toContain('XK');
        expect(codes).not.toContain('EU');
        expect(codes).not.toContain('UN');
        expect(codes).not.toContain('QO');
        expect(codes).not.toContain('YU'); // retired: now RS
        expect(codes).not.toContain('UK'); // alias of GB
        expect(codes).not.toContain('IC'); // reserved, not a country
        expect(codes).toHaveLength(new Set(codes).size);
        const sorted = [...countries].sort((a, b) =>
            a.name.localeCompare(b.name),
        );
        expect(countries).toEqual(sorted);
    });

    it('offers the region groups the backend accepts', () => {
        expect(regionGroups.map((g) => g.code)).toEqual([
            'EU',
            'EEA',
            'EUROPE',
        ]);
    });

    it('lists IANA timezones with UTC first', () => {
        expect(timezones[0]).toBe('UTC');
        expect(timezones).toContain('Europe/Belgrade');
        expect(timezones.filter((z) => z === 'UTC')).toHaveLength(1);
    });
});
