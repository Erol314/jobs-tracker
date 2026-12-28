import { router } from '@inertiajs/vue3';
import { run, update } from '@/routes/sources';

export type Board = {
    key: string;
    name: string;
    homepage: string;
    enabled: boolean;
    last_run_at: string | null;
    last_found: number | null;
    last_matched: number | null;
    last_pages: number | null;
    last_added: number | null;
    last_error: string | null;
    jobs: number;
    kept: number;
    status: 'idle' | 'queued' | 'running';
    progress: { step: string; percent: number } | null;
    worker_missing: boolean;
    api_key: boolean | null;
    // Company board sources (Greenhouse, Ashby, Lever, Workable) only.
    companies: { total: number; enabled: number; user: number } | null;
};

export type SourcesProps = {
    boards: Board[];
    manual: { jobs: number; kept: number };
    keywords: string[];
    maxNew: number;
};

/** Each board's icon, from the board's own site (see NOTICE.md). */
const LOGOS: Record<string, string> = {
    himalayas: '/images/sources/himalayas.png',
    remotive: '/images/sources/remotive.png',
    remoteok: '/images/sources/remoteok.png',
    arbeitnow: '/images/sources/arbeitnow.svg',
    fourdayweek: '/images/sources/fourdayweek.png',
    jobicy: '/images/sources/jobicy.png',
    weworkremotely: '/images/sources/weworkremotely.png',
    hackernews: '/images/sources/hackernews.svg',
    greenhouse: '/images/sources/greenhouse.png',
    ashby: '/images/sources/ashby.png',
    lever: '/images/sources/lever.png',
    workable: '/images/sources/workable.png',
};
export const logo = (key: string): string | null => LOGOS[key] ?? null;

export const ago = (v: string) => {
    const minutes = Math.round((Date.now() - new Date(v).getTime()) / 60000);
    if (minutes < 1) return 'just now';
    if (minutes < 60) return `${minutes} min ago`;
    const hours = Math.round(minutes / 60);
    return hours < 48 ? `${hours} h ago` : `${Math.round(hours / 24)} days ago`;
};

/** "1 page" / "15 pages", for boards read page by page. */
export const pages = (n: number) => `${n} ${n === 1 ? 'page' : 'pages'}`;

export const saved = (s: { jobs: number; kept: number }) =>
    `${s.jobs} jobs saved` +
    (s.jobs > s.kept ? `, ${s.jobs - s.kept} of them auto-skipped` : '');

export const toggle = (b: Board) =>
    router.patch(
        update(b.key).url,
        { enabled: !b.enabled },
        { preserveScroll: true },
    );

export const fetchNow = (b: Board) =>
    router.post(run(b.key).url, {}, { preserveScroll: true });

export const active = (b: Board) => b.status !== 'idle';

/** Finished within the last hour: its "new" count is still news. */
export const recent = (b: Board) =>
    !!b.last_run_at &&
    Date.now() - new Date(b.last_run_at).getTime() < 60 * 60 * 1000;

/** One word for the board's state, for colour and badges. */
export const health = (
    b: Board,
): 'off' | 'busy' | 'error' | 'fresh' | 'never' | 'ok' => {
    if (!b.enabled) return 'off';
    if (active(b)) return 'busy';
    if (b.last_error) return 'error';
    if (!b.last_run_at) return 'never';
    return b.last_added && recent(b) ? 'fresh' : 'ok';
};

/** Class for links that must look like links: brand colour, visible underline, clear hover. */
export const linkClass = [
    'font-medium text-primary underline decoration-primary/40 underline-offset-4',
    'transition-colors hover:decoration-primary hover:text-primary/80',
].join(' ');
