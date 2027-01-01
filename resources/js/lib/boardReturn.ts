// Remembers which list the owner opened a job from (the board with its search, or the auto-skipped list) and how far
// it was scrolled, so "Back" on the job page lands exactly there. Kept for this browser tab only.

const KEY = 'board-return';

/** How far the page (y) and the lanes in it (x) are scrolled. */
type Spot = { url: string; x: number; y: number };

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
        const spot: unknown = JSON.parse(sessionStorage.getItem(KEY) ?? 'null');

        return typeof spot === 'object' &&
            spot !== null &&
            'url' in spot &&
            typeof spot.url === 'string' &&
            spot.url.startsWith('/')
            ? (spot as Spot)
            : null;
    } catch {
        return null;
    }
};

const here = (): string => window.location.pathname + window.location.search;

export const rememberBoard = (x: number): void =>
    sessionStorage.setItem(
        KEY,
        JSON.stringify({ url: here(), x, y: window.scrollY }),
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
    const asked = returning;
    returning = popped = false;

    return asked || spot?.url === here() ? spot : null;
};
