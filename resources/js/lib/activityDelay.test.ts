import { describe, expect, it } from 'vite-plus/test';
import { nextDelay, START_DELAY } from './activityDelay';

const checks = { tasks: [{ key: 'checks', percent: 20 }] };
const board = (percent: number) => ({
    tasks: [{ key: 'board:remotive', percent }],
});

describe('nextDelay', () => {
    it('asks less and less often while nothing changes, up to 10 s', () => {
        let delay = START_DELAY;
        const seen = [delay];
        for (let i = 0; i < 6; i++)
            seen.push((delay = nextDelay(delay, checks, checks)));
        expect(seen).toEqual([3000, 4500, 6750, 10000, 10000, 10000, 10000]);
    });

    it('speeds up again when something changed', () => {
        expect(nextDelay(10000, null, checks)).toBe(START_DELAY);
    });

    it('follows a board fetch closely', () => {
        expect(nextDelay(10000, board(10), board(30))).toBe(2000);
    });

    it('waits long when the app does not answer', () => {
        expect(nextDelay(2000, checks, null)).toBe(10000);
    });
});
