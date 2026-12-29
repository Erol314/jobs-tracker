import { describe, expect, it } from 'vite-plus/test';
import { eligibilityHint, fitHint, HINTS, remoteHint } from './chipHints';

const card = {
    eligibility: 'likely',
    fit_score: 45,
    fit: {
        source: 'requirements',
        missing_must: 2,
        cap: 45,
        domain_bonus: 4,
        red_flag_penalty: 0,
    },
    remote_policy_type: 'remote_regions',
    distance_km: 12,
    days_in_stage: 1,
};

describe('chip hints', () => {
    it('explain the verdict and the place of work', () => {
        expect(eligibilityHint(card)).toBe('They can probably hire you');
        expect(remoteHint(card)).toMatch(/only from some regions/);
        expect(remoteHint({ ...card, remote_policy_type: 'new' })).toMatch(
            /does not say/,
        );
    });

    it('name the must-haves that hold the fit score down', () => {
        expect(fitHint(card)).toBe('CV match out of 100, 2 must-haves missing');
        expect(fitHint({ ...card, fit: null })).toBe('CV match out of 100');
    });

    it('stay short', () => {
        const all = [
            ...['eligible', 'likely', 'unclear', 'not_eligible'].map((v) =>
                eligibilityHint({ ...card, eligibility: v }),
            ),
            fitHint(card),
            ...Object.values(HINTS),
        ];
        for (const hint of all) {
            expect(hint).not.toBe('');
            expect(hint.length).toBeLessThanOrEqual(45);
        }
    });
});
