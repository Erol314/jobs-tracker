import type { PageChange } from '@/lib/pageApp';

// Finds the script that froze a page. While scripts start, a note about them is kept in the browser. It goes away once
// the page has stayed alive for a moment, or was left in the usual way. A note that is still there later was written by
// a page that never came back, so whatever it was starting is switched off, also when the owner opens a new tab.

type Script = Pick<PageChange, 'id' | 'title'>;
export type Note = {
    /** When the last of the scripts was started. */
    at: number;
    /** Which load of the app wrote it; the windows of the Windows 95 desktop share one, and one thread. */
    load: string;
    /** The script that has not handed control back yet. */
    now: number | null;
    scripts: Script[];
};

const PREFIX = 'clippy-starting:';
/** A page that is alive this long after its scripts started is fine. */
const FINE_MS = 5000;
/** After this long, a note belongs to a page that is not. Timers of a tab in the background run late. */
const LATE_MS = 8000;

/** What the notes of other pages say: scripts to switch off, and scripts to wait with until their page has lived on. */
export const judge = (
    notes: Note[],
    load: string,
    time: number,
): { guilty: Script[]; unclear: number[]; wait: number } => {
    const others = notes.filter((n) => n.load !== load);
    const late = others.filter((n) => time - n.at >= LATE_MS);
    const young = others.filter((n) => time - n.at < LATE_MS);
    const guilty = new Map(
        late
            // One of them never came back. If all did, any of them may have frozen the page a moment later.
            .flatMap(({ now, scripts }) =>
                now === null ? scripts : scripts.filter((s) => s.id === now),
            )
            .map((s) => [s.id, s]),
    );

    return {
        guilty: [...guilty.values()],
        unclear: young.flatMap((n) => n.scripts.map((s) => s.id)),
        wait: Math.max(0, ...young.map((n) => n.at + LATE_MS - time)),
    };
};

const loadId = () => {
    try {
        return String((window.top ?? window).performance.timeOrigin);
    } catch {
        return String(performance.timeOrigin);
    }
};

/** Reads the notes of all pages and drops those of pages that are gone. */
export const readNotes = () => {
    const notes: Note[] = [];
    try {
        for (const key of Object.keys(localStorage)) {
            if (!key.startsWith(PREFIX)) continue;
            try {
                const note = JSON.parse(localStorage.getItem(key)!) as Note;
                notes.push(note);
                if (Date.now() - note.at >= LATE_MS)
                    localStorage.removeItem(key);
            } catch {
                localStorage.removeItem(key);
            }
        }
    } catch {
        // No storage in this browser: nothing was noted either.
    }

    return judge(notes, loadId(), Date.now());
};

/** Keeps this page's own note. */
export const createGuard = () => {
    const key = PREFIX + Math.random().toString(36).slice(2);
    let note: Note | null = null;
    let timer: ReturnType<typeof setTimeout> | undefined;

    const write = () => {
        try {
            if (note) localStorage.setItem(key, JSON.stringify(note));
            else localStorage.removeItem(key);
        } catch {
            // Full or not allowed: the script runs without the safety net.
        }
    };
    const clear = () => {
        clearTimeout(timer);
        if (!note) return;
        note = null;
        write();
    };

    return {
        clear,
        /** Runs the function that starts this script. */
        watch<T>({ id, title }: Script, start: () => T): T {
            note = {
                at: Date.now(),
                load: loadId(),
                now: id,
                scripts: [...(note?.scripts ?? []), { id, title }],
            };
            write();
            try {
                return start();
            } finally {
                note.now = null;
                write();
                clearTimeout(timer);
                timer = setTimeout(clear, FINE_MS);
            }
        },
    };
};
