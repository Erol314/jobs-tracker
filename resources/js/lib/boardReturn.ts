import { framed } from '@/lib/framed';
import { pageScrollTop } from '@/lib/pageScroll';

// Remembers which list the owner opened a job from (the board with its search, or the auto-skipped list) and how far
// it was scrolled, so "Back" on the job page lands exactly there. Kept for this browser tab (or window
// of the Windows 95 desktop) only.

const KEY = framed ? `board-return:${window.name}` : 'board-return';

/** How far the page (y) and the lanes in it (x, laneY) are scrolled. */
type Spot = { url: string; x: number; y: number; laneY: number };

let returning = false;

// The browser's own Back button leads there too.
let popped = false;
if (typeof window !== 'undefined') {
    window.addEventListener('popstate', () => {
        popped = true;
        setTimeout(() => (popped = false), 1000);
    });
}

const read = (): Spot | null => {
    try {
        const spot = JSON.parse(sessionStorage.getItem(KEY) ?? 'null');

        return typeof spot?.url === 'string' && spot.url.startsWith('/')
            ? spot
            : null;
    } catch {
        return null;
    }
};

export const rememberBoard = (x: number, laneY: number): void =>
    sessionStorage.setItem(
        KEY,
        JSON.stringify({
            url: window.location.pathname + window.location.search,
            x,
            y: pageScrollTop(),
            laneY,
        }),
    );

/** Where "Back" goes: the list the job was opened from, or the plain board. */
export const boardReturn = (fallback: string) => {
    const url = read()?.url ?? fallback;

    return {
        url,
        label: url.includes('view=skipped')
            ? 'Back to auto-skipped'
            : 'Back to board',
    };
};

export const markReturning = (): void => {
    returning = true;
};

/** The scroll position to restore, once, when the board was reached through "Back". */
export const takeReturnSpot = (): Spot | null => {
    const spot = returning || popped ? read() : null;
    const here = window.location.pathname + window.location.search;
    const asked = returning;
    returning = popped = false;

    return asked || spot?.url === here ? spot : null;
};
