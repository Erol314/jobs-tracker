import { describe, expect, it } from 'vite-plus/test';
import type { Theme } from './registry';
import { contrastSuggestion } from './registry';

describe('contrastSuggestion', () => {
    const plain: Theme = { id: 'plain', label: 'Plain', modes: ['light'] };
    const strong: Theme = {
        id: 'strong',
        label: 'Strong',
        modes: ['light', 'dark'],
        forContrast: true,
    };

    it('points to the theme made for contrast when the system asks for more', () => {
        expect(contrastSuggestion([plain, strong], 'plain', true)).toBe(strong);
    });

    it('says nothing when the system does not ask, or when no theme is made for it', () => {
        expect(contrastSuggestion([plain, strong], 'plain', false)).toBeNull();
        expect(contrastSuggestion([plain], 'plain', true)).toBeNull();
    });
});
