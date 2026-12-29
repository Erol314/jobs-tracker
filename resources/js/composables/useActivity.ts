import { router, usePage } from '@inertiajs/vue3';
import { defaultDocument, useEventListener } from '@vueuse/core';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    readonly,
    shallowRef,
    watch,
} from 'vue';
import { toast } from 'vue-sonner';
import { api, ApiError } from '@/lib/api';
import { nextDelay, START_DELAY } from '@/lib/activityDelay';
import { framed, heard } from '@/lib/framed';
import { activity as activityRoute } from '@/routes';

export type ActivityTask = {
    key: string;
    label: string;
    percent: number | null;
};
export type Activity = {
    paused: boolean;
    /** There is work, and no worker running to do it. */
    stalled: boolean;
    tasks: ActivityTask[];
    version: string;
};

export const STALLED =
    'Background work is not running. Start the app with “composer dev”.';

/** What a page wants reloaded when something it shows has changed; everything when `only` is left out. */
type PageReload = { only?: string[]; hold?: () => boolean };

/** Coming back to the tab after this long is worth one look at what happened meanwhile. */
const AWAY_MS = 60_000;
/** A reload that failed is tried again this much later, but not forever. */
const RETRY_MS = 10_000;
const RETRIES = 5;

const live = shallowRef<Activity | null>(null);
let pageReload: PageReload | null = null;
let reloadWaiting = false;
let failures = 0;
let askNow = () => {};

/** Asks at once what runs in the background, instead of when it is next due. */
export const askActivity = () => askNow();

/**
 * Loads this page's data again; waits while the page is in the middle of something. Only what background work changes,
 * and what else is named, unless something was changed by hand: then all of it.
 */
export const reloadPage = (also: string[] | 'all' = []) => {
    if (pageReload?.hold?.()) {
        reloadWaiting = true; // e.g. a card is being dragged; done when it is dropped
        return;
    }
    reloadWaiting = false;
    const some = pageReload ? pageReload.only : [];
    const only =
        also === 'all' || !some ? [] : [...some, 'repliesNeedingYou', ...also];
    // Nobody asked for this reload, so an error in it opens no window over the page.
    const failed = () => {
        if (failures++ < RETRIES) setTimeout(() => reloadPage(also), RETRY_MS);

        return false;
    };
    router.reload({
        only,
        onSuccess: () => (failures = 0),
        onHttpException: failed,
        onNetworkError: failed,
    });
};

export const useActivity = () => ({
    activity: readonly(live),
    paused: computed(() => live.value?.paused ?? false),
    /** The board, job check or CV reading with this key, while it runs. */
    task: (key: string) => live.value?.tasks.find((t) => t.key === key),
});

/** Keeps this page's data fresh: called by a page that shows something the background work changes. */
export function useActivityReload(options: PageReload = {}) {
    onMounted(() => (pageReload = options));
    onBeforeUnmount(() => {
        if (pageReload !== options) return;
        pageReload = null;
        reloadWaiting = false;
    });
    if (options.hold)
        watch(options.hold, (held) => {
            if (!held && reloadWaiting) reloadPage();
        });
}

/**
 * The app's only timer. Asks one small question while something runs in the background, less and less often while
 * nothing changes, and never when all is quiet or the tab is hidden. Runs once, in the layout.
 */
export function useActivityPolling() {
    const page = usePage();
    let timer: ReturnType<typeof setTimeout> | undefined;
    let delay = START_DELAY;
    let askedAt = Date.now();
    let latest = 0;
    let shownVersion = '';
    let signedOut = false;

    const plan = () => {
        clearTimeout(timer);
        // No document: the page is being drawn on the server, which must not start timers.
        if (!defaultDocument || defaultDocument.hidden) return;
        if (signedOut) return;
        if (framed || !live.value?.tasks.length) return;
        timer = setTimeout(ask, delay);
    };

    const ask = async () => {
        clearTimeout(timer);
        if (signedOut || framed) return;
        const mine = ++latest;
        askedAt = Date.now();
        try {
            const now = await api<Activity>(activityRoute());
            if (mine !== latest) return; // a page load brought something newer meanwhile
            delay = nextDelay(delay, live.value, now);
            live.value = now;
            if (now.version !== shownVersion) {
                shownVersion = now.version;
                reloadPage();
            }
        } catch (error) {
            delay = nextDelay(delay, null, null);
            if (
                error instanceof ApiError &&
                [401, 419].includes(error.status)
            ) {
                signedOut = true;
                toast.error('You are signed out. Sign in again to go on.', {
                    duration: Infinity,
                    action: {
                        label: 'Sign in',
                        onClick: () => window.location.reload(),
                    },
                });
            }
        }
        if (mine === latest) plan();
    };

    watch(
        () => page.props.activity,
        (now) => {
            if (!now) return;
            latest++;
            live.value = now;
            shownVersion = now.version;
            askedAt = Date.now();
            delay = START_DELAY;
            plan();
        },
        { immediate: true },
    );

    onMounted(() => (askNow = () => void ask()));
    // The browser's Back button shows a page as it was when it was left.
    onBeforeUnmount(
        router.on('navigate', ({ detail: { type } }) => {
            if (type === 'history') setTimeout(ask);
        }),
    );

    // In a window of the Windows 95 desktop: the desktop asks, for all of them.
    useEventListener('message', (event: MessageEvent) => {
        const message = framed ? heard(event) : null;
        if (message?.kind === 'reload') reloadPage('all');
        if (message?.kind !== 'activity') return;
        live.value = message.activity;
        if (message.activity.version === shownVersion) return;
        shownVersion = message.activity.version;
        reloadPage();
    });
    useEventListener(defaultDocument, 'visibilitychange', () => {
        if (framed) return;
        if (!defaultDocument?.hidden && Date.now() - askedAt > AWAY_MS)
            void ask();
        else plan();
    });
    onBeforeUnmount(() => {
        clearTimeout(timer);
        askNow = () => {};
    });
}
