<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import {
    defaultDocument,
    defaultWindow,
    StorageSerializers,
    useEventListener,
    useLocalStorage,
    useSessionStorage,
} from '@vueuse/core';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import { toast } from 'vue-sonner';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { useSidebar } from '@/components/ui/sidebar';
import { SIDEBAR_WIDTH } from '@/components/ui/sidebar/utils';
import DesktopIcons95 from '@/themes/win95/desktop/DesktopIcons95.vue';
import Window95 from '@/themes/win95/desktop/Window95.vue';
import WindowButtons95 from '@/themes/win95/desktop/WindowButtons95.vue';
import {
    askActivity,
    reloadPage,
    useActivity,
} from '@/composables/useActivity';
import {
    placeWindow,
    releaseWindow,
    SMALLEST,
    useWindowDrag,
} from '@/themes/win95/desktop/useWindowDrag';
import type { DesktopMessage } from '@/lib/framed';
import { heard, setFrontFrame, tell } from '@/lib/framed';
import { redrawScrollbars } from '@/lib/pageScroll';
import type { Desk, Rect } from '@/themes/win95/desktop/windowRect';
import {
    fitRect,
    moveRect,
    resizeRect,
} from '@/themes/win95/desktop/windowRect';
import { board, dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

/**
 * The Windows 95 desktop: the taskbar, whose Start opens the side panel, the page as a window on it, and the further
 * windows that Start opens. On a phone there is only the taskbar.
 */
const props = defineProps<{ breadcrumbs: BreadcrumbItem[] }>();

type Shape = { rect: Rect | null; maximized: boolean };
type Extra = {
    id: string;
    url: string;
    title: string;
    rect: Rect;
    maximized: boolean;
    minimized: boolean;
};
const MAIN = 'main';
/** Every window is a whole page, so there is an end to it. */
const MOST = 6;
const TASKBAR = 30;

const page = usePage();
const {
    open,
    isMobile,
    peek,
    openMobile,
    holdPanel,
    hidePanel,
    setOpen,
    setOpenMobile,
} = useSidebar();
const { activity } = useActivity();

const store = { initOnMounted: true, serializer: StorageSerializers.object };
const shape = useLocalStorage<Shape>(
    'win95-window',
    { rect: null, maximized: true },
    store,
);
const extras = useSessionStorage<Extra[]>('win95-windows', [], store);
const minimized = ref(false);
const closed = ref(false);
/** The windows from back to front. */
const order = ref<string[]>([MAIN]);
const ready = ref(false);
/** The screen has been wide enough for windows. They then stay loaded, though out of sight, while it is not. */
const wide = ref(false);

const title = computed(
    () => props.breadcrumbs.at(-1)?.title ?? page.props.name,
);
const tasks = computed(() => [
    ...(closed.value
        ? []
        : [{ id: MAIN, title: title.value, minimized: minimized.value }]),
    ...extras.value,
]);
const front = computed(() => {
    if (isMobile.value) return MAIN;
    const shown = tasks.value.filter((t) => !t.minimized).map((t) => t.id);

    return order.value.findLast((id) => shown.includes(id)) ?? null;
});
const depth = (id: string) => 11 + order.value.indexOf(id);
const raise = (id: string) => {
    if (order.value.at(-1) === id) return;
    order.value = [...order.value.filter((o) => o !== id), id];
};

/** A maximized window hides the desktop, so its icons cannot be reached with the keyboard either. */
const covered = computed(
    () =>
        (shape.value.maximized && !minimized.value && !closed.value) ||
        extras.value.some((w) => w.maximized && !w.minimized),
);

// Sizes.
/** Where the pinned side panel ends; 0 while it is not pinned. */
const left = computed(() =>
    ready.value && open.value && !isMobile.value
        ? parseFloat(SIDEBAR_WIDTH) *
          parseFloat(getComputedStyle(document.documentElement).fontSize)
        : 0,
);
const screen = (): Desk => ({
    w: document.documentElement.clientWidth,
    h: window.innerHeight - TASKBAR,
});
const desk = (): Desk => ({ ...screen(), left: left.value });
const usual = (nth = 0): Rect => {
    const { w, h } = desk();
    const room = w - left.value;

    return fitRect(
        {
            x: Math.round(left.value + room * 0.06) + nth * 28,
            y: Math.round(h * 0.05) + nth * 28,
            w: Math.round(room * 0.78),
            h: Math.round(h * 0.78),
        },
        desk(),
    );
};

// The page's own window is drawn by the layout, so its place is set on the element itself.
const mainWindow = () =>
    document.querySelector<HTMLElement>("[data-slot='sidebar-inset']");
const mainMaximized = computed(() => shape.value.maximized);
/** For the next time the app is loaded: app.blade.php puts the window there before anything is drawn. */
const remember = (rect: Rect | null) => {
    if (!rect) return localStorage.removeItem('win95-place');
    const screen = `${window.innerWidth}x${window.innerHeight}`;
    localStorage.setItem('win95-place', JSON.stringify({ screen, ...rect }));
};
const arrange = () => {
    const el = mainWindow();
    if (!el) return;
    if (isMobile.value) {
        releaseWindow(el);
        for (const key of ['window', 'maximized', 'minimized', 'active']) {
            delete el.dataset[key];
        }
        el.style.zIndex = '';

        return;
    }
    el.dataset.window = MAIN;
    el.dataset.active = String(front.value === MAIN);
    el.toggleAttribute('data-maximized', mainMaximized.value);
    el.toggleAttribute('data-minimized', minimized.value || closed.value);
    el.style.zIndex = String(depth(MAIN));
    const rect = mainMaximized.value
        ? null
        : fitRect(shape.value.rect ?? usual(), desk());
    if (rect) placeWindow(el, rect);
    else releaseWindow(el);
    remember(rect);
};
watch([shape, isMobile, minimized, closed, front, order, left], arrange, {
    flush: 'post',
});
// Windows shrink with the browser, and get their size back with it.
const resizes = ref(0);
const fitted = (w: Extra) => {
    void resizes.value; // so that it is worked out again

    return fitRect(w.rect, desk());
};
useEventListener(defaultWindow, 'resize', () => {
    arrange();
    resizes.value++;
});

const extra = (id: string | undefined) => extras.value.find((w) => w.id === id);
const toggle = (id: string) => {
    const w = extra(id);
    if (w) w.maximized = !w.maximized;
    else
        shape.value = {
            rect: shape.value.rect ?? usual(),
            maximized: !shape.value.maximized,
        };
    raise(id);
};
/** Focus goes along to the window that is now in front, so that the keyboard is never left on something gone. */
const focusFront = async () => {
    await nextTick();
    const id = front.value;
    const el =
        id === null
            ? document.querySelector<HTMLElement>("[data-slot='start']")
            : (frames.get(id) ?? mainWindow());
    if (id === MAIN) el?.setAttribute('tabindex', '-1');
    el?.focus({ preventScroll: true });
};
const minimize = (id: string) => {
    const w = extra(id);
    if (w) w.minimized = true;
    else minimized.value = true;
    void focusFront();
};
const show = (id: string) => {
    const w = extra(id);
    if (w) {
        w.minimized = false;
        catchUp(id);
    }
    if (!w) minimized.value = closed.value = false;
    raise(id);
};
const close = (id: string) => {
    if (id === MAIN) closed.value = true;
    else order.value = order.value.filter((o) => o !== id);
    missed.delete(id);
    extras.value = extras.value.filter((w) => w.id !== id);
    void focusFront();
};
const pressTask = (id: string) => {
    if (front.value === id) return minimize(id);
    show(id);
    void focusFront();
};
/** The arrow keys on a window's buttons move it, with Shift they resize it. */
const nudge = (id: string, x: number, y: number, resize: boolean) => {
    const w = extra(id);
    if ((w ?? shape.value).maximized) return;
    const from = fitRect(w?.rect ?? shape.value.rect ?? usual(), desk());
    const rect = resize
        ? resizeRect(from, 'se', x, y, SMALLEST, desk())
        : moveRect(from, x, y, desk());
    if (w) w.rect = rect;
    else shape.value = { rect, maximized: false };
};

useWindowDrag({
    // Dialogs and Clippy's chat lie over the panel.
    desk: (el) => (el.dataset.window ? desk() : screen()),
    pressed: (el) => el.dataset.window && raise(el.dataset.window),
    loosen: (el) => {
        const w = extra(el.dataset.window);
        const size = w?.rect ?? shape.value.rect ?? usual();
        if (w) w.maximized = false;
        else {
            shape.value = {
                rect: fitRect(size, desk()),
                maximized: false,
            };
        }
        el.removeAttribute('data-maximized');

        return fitRect(size, desk());
    },
    dropped: (el, rect) => {
        const w = extra(el.dataset.window);
        if (w) w.rect = rect;
        else if (el.dataset.window) shape.value = { rect, maximized: false };
    },
    titleDoubleClicked: (el) => el.dataset.window && toggle(el.dataset.window),
});

useEventListener(defaultDocument, 'focusin', ({ target }: FocusEvent) => {
    const id = (target as Element).closest<HTMLElement>('[data-window]')
        ?.dataset.window;
    if (id) raise(id);
});

// Start: every entry opens a window, or brings the one with that page to the front.
const pathOf = (url: string) => {
    const path = new URL(url, window.location.origin).pathname;

    return path === dashboard().url ? board().url : path;
};
const openPage = (url: string) => {
    const path = pathOf(url);
    const there = extras.value.find((w) => pathOf(w.url) === path);
    if (there) return show(there.id);
    if (pathOf(page.url) === path) return show(MAIN);
    if (closed.value) return router.visit(url);
    if (extras.value.length >= MOST) {
        toast.info('That is a lot of windows. Close one first.');

        return;
    }
    const id = `window-${Date.now()}-${extras.value.length}`;
    extras.value = [
        ...extras.value,
        {
            id,
            url,
            title: 'Opening…',
            rect: usual(extras.value.length + 1),
            maximized: false,
            minimized: false,
        },
    ];
    raise(id);
};
useEventListener(
    defaultDocument,
    'click',
    (event: MouseEvent) => {
        if (isMobile.value || event.button !== 0) return;
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }
        const link = (event.target as Element).closest?.<HTMLAnchorElement>(
            ":is([data-slot='sidebar-panel'], [data-slot='dropdown-menu-content']) a[href]",
        );
        if (!link || link.target === '_blank') return;
        if (link.origin !== window.location.origin) return;
        event.preventDefault(); // which also keeps the link itself from navigating
        openPage(link.pathname + link.search);
        hold(false);
        void focusFront();
    },
    { capture: true },
);

const held = ref(false);
const hold = (on: boolean) => {
    held.value = on;
    if (on) holdPanel(true);
    else hidePanel();
};
const startShown = computed(() =>
    isMobile.value ? openMobile.value : open.value || peek.value,
);
const start = () => {
    if (isMobile.value) setOpenMobile(!openMobile.value);
    else if (open.value) setOpen(false);
    else hold(!held.value);
};
/** With the keyboard the first entry has the focus at once, as the menu is far from its button in the page. */
const startByKey = async () => {
    await nextTick();
    if (held.value)
        document
            .querySelector<HTMLElement>("[data-slot='sidebar-panel'] a[href]")
            ?.focus();
};
useEventListener(
    defaultDocument,
    'keydown',
    (event: KeyboardEvent) => {
        if (event.key !== 'Escape' || !held.value) return;
        if (document.querySelector('[role=menu]')) return; // that one closes first
        document.querySelector<HTMLElement>("[data-slot='start']")?.focus();
        hold(false);
    },
    { capture: true },
);
useEventListener(defaultDocument, 'pointerdown', (event: PointerEvent) => {
    const inside = (event.target as Element | null)?.closest?.(
        '[data-slot=sidebar-panel], [data-slot=taskbar], [role=menu]',
    );
    if (held.value && !inside) hold(false);
});
watch(
    () => page.url.split('?')[0], // a search in a window behind must not bring it to the front
    () => {
        if (held.value) hold(false);
        show(MAIN);
    },
);

// Talking with the pages in the other windows.
const frames = new Map<string, HTMLIFrameElement>();
const keepFrame = (id: string, el: HTMLIFrameElement | null) => {
    if (el) frames.set(id, el);
    else frames.delete(id);
};
/** What a minimized window has not heard: it loads nothing until it is shown again. */
const missed = new Map<string, Map<string, DesktopMessage>>();
const inform = (id: string, message: DesktopMessage) => {
    if (extra(id)?.minimized) {
        if (!missed.has(id)) missed.set(id, new Map());
        missed.get(id)!.set(message.kind, message);
    } else tell(frames.get(id)?.contentWindow, message);
};
const catchUp = (id: string) => {
    missed
        .get(id)
        ?.forEach((message) => tell(frames.get(id)?.contentWindow, message));
    missed.delete(id);
};
const tellOthers = (except?: string) =>
    frames.forEach((_, id) => {
        if (id !== except) inform(id, { kind: 'reload' });
    });
useEventListener('message', (event: MessageEvent) => {
    const message = heard(event);
    const id = [...frames].find(
        ([, frame]) => frame.contentWindow === event.source,
    )?.[0];
    const w = extra(id);
    if (!message || !w) return;
    if (message.kind === 'page') {
        w.title = message.title;
        w.url = message.url;
        askActivity(); // that page may have started something
    }
    if (message.kind === 'front') {
        raise(w.id);
        if (held.value) hold(false);
    }
    if (message.kind === 'changed') {
        reloadPage('all');
        tellOthers(w.id);
    }
});
onBeforeUnmount(
    router.on('finish', ({ detail: { visit } }) => {
        if (visit.method !== 'get' && visit.completed) tellOthers();
    }),
);
watch(activity, (now) => {
    if (!now) return;
    const plain = JSON.parse(JSON.stringify(now));
    frames.forEach((_, id) =>
        inform(id, { kind: 'activity', activity: plain }),
    );
});
watch(
    front,
    (id) => setFrontFrame((id && id !== MAIN && frames.get(id)) || null),
    { flush: 'post' },
);

onBeforeUnmount(
    router.on('navigate', () => requestAnimationFrame(redrawScrollbars)),
);

const clock = () =>
    new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
const time = ref(clock());
let timer: ReturnType<typeof setTimeout> | undefined;
const tick = () => {
    time.value = clock();
    timer = setTimeout(tick, 60_000 - (Date.now() % 60_000));
};
onMounted(() => {
    order.value = [...extras.value.map((w) => w.id), MAIN];
    ready.value = true;
    wide.value = !isMobile.value;
    arrange();
    delete document.documentElement.dataset.w95Place; // from here on arrange() does it
    tick();
});
watch(isMobile, (small) => (wide.value ||= !small));
// Another theme: the page goes back into the normal layout.
onBeforeUnmount(() => {
    clearTimeout(timer);
    hold(false);
    setFrontFrame(null);
    const el = mainWindow();
    if (!el) return;
    releaseWindow(el);
    for (const key of ['window', 'maximized', 'minimized', 'active']) {
        delete el.dataset[key];
    }
    el.style.zIndex = '';
});
</script>

<template>
    <template v-if="ready && wide">
        <DesktopIcons95 v-if="!isMobile" :covered="covered" @open="openPage" />
        <Window95
            v-for="w in extras"
            v-show="!isMobile"
            :key="w.id"
            v-bind="w"
            :rect="fitted(w)"
            :active="front === w.id"
            :depth="depth(w.id)"
            @minimize="minimize(w.id)"
            @toggle="toggle(w.id)"
            @close="close(w.id)"
            @nudge="(...by) => nudge(w.id, ...by)"
            @frame="keepFrame(w.id, $event)"
        />
        <Teleport v-if="!isMobile" to="[data-slot='page-header']">
            <WindowButtons95
                :maximized="mainMaximized"
                :name="title"
                @minimize="minimize(MAIN)"
                @toggle="toggle(MAIN)"
                @close="close(MAIN)"
                @nudge="(...by) => nudge(MAIN, ...by)"
            />
        </Teleport>
    </template>
    <footer data-slot="taskbar" data-test="taskbar">
        <button
            type="button"
            data-slot="start"
            :aria-expanded="startShown"
            :data-pressed="startShown"
            @click="(start(), $event.detail || startByKey())"
        >
            <AppLogoIcon class="size-4 fill-current" />Start
        </button>
        <button
            v-for="t in isMobile ? tasks.slice(0, 1) : tasks"
            :key="t.id"
            type="button"
            data-slot="task"
            data-test="task"
            :data-pressed="front === t.id"
            :disabled="isMobile"
            :title="t.title"
            @click="pressTask(t.id)"
        >
            <span class="truncate">{{ t.title }}</span>
        </button>
        <time data-slot="clock">{{ time }}</time>
    </footer>
</template>
