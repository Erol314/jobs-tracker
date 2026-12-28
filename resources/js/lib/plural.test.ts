import { expect, it } from 'vite-plus/test';
import { plural } from './plural';

it('counts in words', () => {
    expect(plural(1, 'job')).toBe('1 job');
    expect(plural(0, 'job')).toBe('0 jobs');
    expect(plural(2, 'reply', 'replies')).toBe('2 replies');
});
