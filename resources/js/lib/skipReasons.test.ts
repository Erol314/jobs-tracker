import { expect, it } from 'vite-plus/test';
import { skipGroups, skipTitle } from './skipReasons';

it('counts skipped jobs per reason, biggest group first', () => {
    const cards = ['keyword', 'not_eligible', 'not_eligible', 'location'].map(
        (skip_reason) => ({ skip_reason }),
    );

    expect(skipGroups(cards)).toEqual([
        { reason: 'not_eligible', count: 2 },
        { reason: 'keyword', count: 1 },
        { reason: 'location', count: 1 },
    ]);
});

it('names known reasons and falls back to the raw value', () => {
    expect(skipTitle('work_mode')).toBe('Work mode');
    expect(skipTitle('some_new_reason')).toBe('some new reason');
});
