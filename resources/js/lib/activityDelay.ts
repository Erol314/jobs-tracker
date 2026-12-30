type Seen = { tasks: { key: string; percent: number | null }[] } | null;

export const START_DELAY = 3000;
/** Nothing runs: one look a minute catches work the scheduler starts, and the AI meter's spend. */
export const IDLE_DELAY = 60_000;
const FAST_DELAY = 2000;
const MAX_DELAY = 10000;

/**
 * How long to wait before asking again what runs in the background: often while a progress bar moves, less and less
 * often while the answer stays the same.
 */
export function nextDelay(delay: number, before: Seen, now: Seen): number {
    if (now === null) return MAX_DELAY; // the app did not answer
    if (JSON.stringify(before) === JSON.stringify(now))
        return Math.min(Math.round(delay * 1.5), MAX_DELAY);
    return now.tasks.some((t) => t.key.startsWith('board:') && t.percent)
        ? FAST_DELAY
        : START_DELAY;
}
