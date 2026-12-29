import { router, usePage } from '@inertiajs/vue3';
import { useEventListener } from '@vueuse/core';
import { onBeforeUnmount, onMounted, watch } from 'vue';
import { toast } from 'vue-sonner';
import { api } from '@/lib/api';
import { framed, heard, tell, tellFrames } from '@/lib/framed';
import type { PageChange } from '@/lib/pageApp';
import { runScript } from '@/lib/pageApp';
import { createGuard, readNotes } from '@/lib/scriptGuard';
import { board } from '@/routes';
import { edit as appearance } from '@/routes/appearance';
import { update } from '@/routes/page-changes';

/** Where the changes are listed. None applies there. */
const LIST = 'settings/Appearance';

const styleOf = (id: number) =>
    document.querySelector(`style[data-page-change="${id}"]`);

/** What applies on this page, and the list of all changes where that is shown (Settings → Appearance). */
const reload = () => router.reload({ only: ['pageChanges', 'changes'] });

/** Loads the changes again, here and in the other windows of the Windows 95 desktop. */
export const refreshPageChanges = () => {
    reload();
    tellFrames({ kind: 'changes' });
};

/** A script ran since the app was loaded. It may have left anything behind; only a new page is surely without it. */
let ran = false;
/** Whatever a script did without `app` ends only with the page. Other windows on the desktop may hold unsaved text. */
const mustLeave = () =>
    ran && !framed && !document.querySelector('[data-window] > iframe');
export const reloadAfterScripts = () => {
    if (ran) window.location.reload();
};

export const switchPageChange = async (
    change: Pick<PageChange, 'id' | 'js'>,
    enabled: boolean,
) => {
    await api(update(change.id), { enabled });
    if (!enabled && change.js) window.location.reload();
    else refreshPageChanges();
};

/** An effect to start once its script runs: none does on Settings → Appearance. */
let due: { id: number; event: string; until: number } | null = null;

/** Starts a saved effect that waits for its event. In the Windows 95 theme it plays on the desktop, not in a window. */
export const startEffect = (id: number, event: string) =>
    tell(framed ? window.parent : window, { kind: 'start', id, event });

/** Lays Clippy's saved changes over every page they are for. Called once, by the layout. */
export function usePageChanges() {
    const page = usePage();
    const guard = createGuard();
    /** By id; one-off scripts have a key of their own. A script stays while its place does. */
    const running = new Map<
        number | symbol,
        { stop: () => void; at: string }
    >();
    const frozen = new Set<number>();
    let unclear: number[] = [];
    let timer: ReturnType<typeof setTimeout> | undefined;

    // What the server said last. A page that comes back with the browser's Back button brings the changes of its time.
    const listed = (): PageChange[] =>
        page.component === LIST
            ? ((page.props.changes as PageChange[] | undefined) ?? []).filter(
                  (c) => c.enabled && !c.once,
              )
            : page.props.pageChanges;
    let changes: PageChange[] = [];

    /** What is above the whole app goes on from page to page; the rest belongs to the page it was started on. */
    const placeOf = ({ overlay }: Pick<PageChange, 'overlay'>) =>
        overlay ? 'app' : `${page.component}|${page.url.split('?')[0]}`;

    const style = (here: PageChange[]) => {
        document
            .querySelectorAll<HTMLElement>('style[data-page-change]')
            .forEach((el) => {
                const id = Number(el.dataset.pageChange);
                if (!here.some((c) => c.id === id && c.css)) el.remove();
            });
        for (const { id, css } of here) {
            if (!css || styleOf(id)) continue;
            const el = document.createElement('style');
            el.dataset.pageChange = String(id);
            el.textContent = css;
            document.head.append(el);
        }
    };

    const apply = () => {
        // For Clippy, who may be asked in another window about this page.
        document.documentElement.dataset.page = page.component;
        const away = page.component === LIST;
        const here = away
            ? []
            : changes.filter(
                  (c) =>
                      !frozen.has(c.id) &&
                      !(c.overlay && framed) &&
                      (c.component === null || c.component === page.component),
              );
        style(here);

        for (const [id, { stop, at }] of running) {
            const change = here.find((c) => c.id === id);
            const stays =
                typeof id === 'symbol'
                    ? !away &&
                      (at === 'app' || at === placeOf({ overlay: false }))
                    : change && at === placeOf(change);
            if (stays) continue;
            running.delete(id);
            stop();
        }
        if (away && mustLeave()) {
            window.location.reload();

            return;
        }
        for (const change of here) {
            if (!change.js || running.has(change.id)) continue;
            if (unclear.includes(change.id)) continue;
            ran = true;
            const stop = guard.watch(change, () => runScript(change));
            running.set(change.id, { stop, at: placeOf(change) });
        }
        if (due && running.has(due.id)) {
            const { event, until } = due;
            due = null;
            if (Date.now() < until) {
                setTimeout(() => window.dispatchEvent(new Event(event)), 300);
            }
        }
    };

    /** Switches off what froze another page, and says so. */
    const checkNotes = () => {
        const { guilty, unclear: young, wait } = readNotes();
        unclear = young;
        clearTimeout(timer);
        if (wait) {
            timer = setTimeout(() => {
                checkNotes();
                apply();
            }, wait + 100);
        }
        if (!guilty.length) return;
        for (const { id } of guilty) {
            frozen.add(id);
            void api(update(id), { enabled: false })
                .then(() => page.component === LIST && reload())
                .catch(() => {});
        }
        const names = guilty.map((c) => `“${c.title}”`).join(' and ');
        toast.error(
            guilty.length === 1
                ? `${names} froze a page, so it is switched off now.`
                : `${names} were starting when a page froze, so they are switched off now. Switch them on one by one.`,
            { duration: 12_000 },
        );
    };

    onMounted(() => {
        changes = listed();
        checkNotes();
        apply();
    });
    // After the new page is drawn.
    watch(() => [page.component, page.url], apply, { flush: 'post' });
    const asked = new Set<string>();
    const forget = [
        // The list needs a page without scripts, so it is opened as a new one at once. Else it would be drawn twice:
        // here, and again by the reload in apply().
        router.on('before', ({ detail: { visit } }) => {
            const { method, only, prefetch, url } = visit;
            if (url.pathname !== appearance().url || page.component === LIST)
                return;
            if (method !== 'get' || only.length || prefetch) return;
            if (!mustLeave()) return;
            window.location.assign(url.href);

            return false;
        }),
        router.on('start', ({ detail: { visit } }) => {
            const { id, only } = visit;
            if (!only.length || only.includes('pageChanges')) asked.add(id);
        }),
        router.on('success', ({ detail: { visitId } }) => {
            if (!visitId || !asked.delete(visitId)) return;
            changes = listed();
            // Off on the server by now. If the owner switches it on again, they know best.
            for (const one of frozen)
                if (!changes.some((c) => c.id === one)) frozen.delete(one);
            apply();
        }),
        router.on('navigate', ({ detail: { type } }) => {
            if (type === 'history' && page.component === LIST) reload();
        }),
    ];
    useEventListener('pagehide', guard.clear);
    useEventListener('message', (event: MessageEvent) => {
        const message = heard(event);
        if (message?.kind === 'changes') reload();
        // A one-off, asked for in the chat: it runs in the window in front.
        if (message?.kind === 'run') {
            ran = true;
            const stop = runScript(message.change);
            running.set(Symbol(message.change.title), {
                stop,
                at: placeOf(message.change),
            });
        }
        if (message?.kind === 'start') {
            const { id, event: name } = message;
            if (running.has(id)) window.dispatchEvent(new Event(name));
            else {
                due = { id, event: name, until: Date.now() + 15_000 };
                router.visit(board());
            }
        }
    });
    onBeforeUnmount(() => {
        clearTimeout(timer);
        guard.clear();
        forget.forEach((off) => off());
        running.forEach(({ stop }) => stop());
        running.clear();
    });
}
