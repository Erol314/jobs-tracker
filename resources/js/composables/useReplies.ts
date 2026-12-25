import { router } from '@inertiajs/vue3';
import {
    CalendarCheck,
    CircleHelp,
    CircleX,
    ClipboardList,
    Inbox,
    Mail,
    MailCheck,
    Trophy,
} from '@lucide/vue';
import type { Component } from 'vue';
import type { ReplyRow } from '@/components/ReplySuggestion.vue';
import { accept, dismiss } from '@/routes/replies';

export type { ReplyRow };

export type RepliesProps = {
    account: {
        email: string;
        provider: string;
        last_check_result: string | null;
        last_synced_at: string | null;
        last_error: string | null;
    } | null;
    pending: ReplyRow[];
    recent: ReplyRow[];
    unmatched: ReplyRow[];
    waiting: ReplyRow[];
    assessmentMode: 'api' | 'claude_code';
};

type Look = { icon: Component; tone: string; dot: string };

// One colour and icon per kind of reply, so the eye finds an interview or an offer before it reads a word.
const LOOKS: Record<string, Look> = {
    interview: {
        icon: CalendarCheck,
        tone: 'bg-emerald-100 text-emerald-800 ring-emerald-600/20 dark:bg-emerald-500/15 dark:text-emerald-300',
        dot: 'bg-emerald-500',
    },
    offer: {
        icon: Trophy,
        tone: 'bg-amber-100 text-amber-900 ring-amber-600/25 dark:bg-amber-500/15 dark:text-amber-300',
        dot: 'bg-amber-500',
    },
    assessment: {
        icon: ClipboardList,
        tone: 'bg-violet-100 text-violet-800 ring-violet-600/20 dark:bg-violet-500/15 dark:text-violet-300',
        dot: 'bg-violet-500',
    },
    question: {
        icon: CircleHelp,
        tone: 'bg-sky-100 text-sky-800 ring-sky-600/20 dark:bg-sky-500/15 dark:text-sky-300',
        dot: 'bg-sky-500',
    },
    rejection: {
        icon: CircleX,
        tone: 'bg-rose-100 text-rose-800 ring-rose-600/20 dark:bg-rose-500/15 dark:text-rose-300',
        dot: 'bg-rose-400',
    },
    acknowledgement: {
        icon: MailCheck,
        tone: 'bg-slate-100 text-slate-700 ring-slate-500/20 dark:bg-slate-500/15 dark:text-slate-300',
        dot: 'bg-slate-400',
    },
    other: {
        icon: Mail,
        tone: 'bg-muted text-muted-foreground ring-border',
        dot: 'bg-muted-foreground/40',
    },
    unsorted: {
        icon: Inbox,
        tone: 'bg-orange-100 text-orange-800 ring-orange-600/20 dark:bg-orange-500/15 dark:text-orange-300',
        dot: 'bg-orange-400',
    },
};

export const look = (r: ReplyRow): Look =>
    LOOKS[r.category_key ?? 'unsorted'] ?? LOOKS.other;

export const categoryLabel = (r: ReplyRow) => r.category ?? 'Not sorted yet';

const STAGES: Record<string, string> = {
    inbox: 'Inbox',
    shortlisted: 'Shortlisted',
    applied: 'Applied',
    in_process: 'In process',
    offer: 'Offer',
    closed: 'Closed',
};
export const stageLabel = (s: string | null) =>
    s ? (STAGES[s] ?? s.replaceAll('_', ' ')) : '';
export const reasonLabel = (s: string | null) =>
    s ? s.replaceAll('_', ' ') : '';

// A company's "logo": its initials on a colour picked from its name, the same colour on every visit.
const AVATARS = [
    'bg-teal-600',
    'bg-sky-600',
    'bg-indigo-500',
    'bg-violet-500',
    'bg-fuchsia-600',
    'bg-rose-500',
    'bg-orange-500',
    'bg-amber-600',
    'bg-lime-600',
    'bg-emerald-600',
];
export const avatarColour = (name: string) => {
    let h = 0;
    for (const c of name) h = (h * 31 + c.charCodeAt(0)) >>> 0;
    return AVATARS[h % AVATARS.length];
};
export const initials = (name: string) =>
    name
        .replace(/\(.*?\)/g, '')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]!.toUpperCase())
        .join('') || '?';
// Who the reply is "about": the company of its job, or the sender when it matched none.
export const who = (r: ReplyRow) => r.job?.company ?? r.from;

export const dateShort = (v: string) =>
    new Date(v).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'short',
    });

export const acceptReply = (r: ReplyRow) =>
    router.visit(accept(r.id), { preserveScroll: true });
export const dismissReply = (r: ReplyRow) =>
    router.visit(dismiss(r.id), { preserveScroll: true });
