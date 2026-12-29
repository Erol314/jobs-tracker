import { defaultDocument, useEventListener } from '@vueuse/core';
import { onBeforeUnmount } from 'vue';
import type {
    Desk,
    Edges,
    Rect,
    Size,
} from '@/themes/win95/desktop/windowRect';
import {
    edgesAt,
    moveRect,
    resizeRect,
} from '@/themes/win95/desktop/windowRect';

/** A page's window gets no smaller than this. */
export const SMALLEST: Size = { w: 360, h: 200 };

/** What can be moved by its title and resized by its frame, the topmost first. */
const WINDOWS = [
    {
        window: "[data-slot='dialog-content']",
        title: "[data-slot='dialog-title']",
        min: { w: 280, h: 140 },
    },
    {
        window: "[data-slot='clippy-panel']",
        title: "[data-slot='clippy-panel'] > header",
        min: { w: 260, h: 240 },
    },
    {
        window: '[data-window]',
        title: "[data-slot='page-header'], [data-slot='window-title']",
        min: SMALLEST,
    },
];
const CONTROLS = 'a[href], button, input, select, textarea, label';
const FRAME = 4;
/** A press that moves less than this is a click. */
const SLACK = 4;

type Grab = {
    el: HTMLElement;
    pointer: number;
    min: Size;
    edges: Edges;
    from: Rect;
    x: number;
    y: number;
    moving: boolean;
};
type Options = {
    /** Where this window may go. */
    desk: (el: HTMLElement) => Desk;
    /** A window was pressed. */
    pressed?: (el: HTMLElement) => void;
    /** A maximized window is pulled loose by its title: the size it takes. */
    loosen?: (el: HTMLElement) => Size;
    dropped?: (el: HTMLElement, rect: Rect) => void;
    titleDoubleClicked?: (el: HTMLElement) => void;
};

export const boundsOf = (el: HTMLElement): Rect => {
    const { left, top, width, height } = el.getBoundingClientRect();

    return { x: left, y: top, w: width, h: height };
};

export const placeWindow = (el: HTMLElement, r: Rect) => {
    el.dataset.floating = '';
    el.style.left = `${r.x}px`;
    el.style.top = `${r.y}px`;
    el.style.width = `${r.w}px`;
    el.style.height = `${r.h}px`;
};
export const releaseWindow = (el: HTMLElement) => {
    delete el.dataset.floating;
    el.style.left = el.style.top = el.style.width = el.style.height = '';
};

/** Moves and resizes the windows of the Windows 95 theme with the pointer. */
export function useWindowDrag(options: Options) {
    const root = document.documentElement;
    let grab: Grab | null = null;

    /** The window under the pointer, the sides the pointer could pull, and whether it is on the title. */
    const under = (event: PointerEvent | MouseEvent) => {
        const target = event.target;
        if (!(target instanceof Element)) return null;
        for (const { window: selector, title, min } of WINDOWS) {
            const el = target.closest<HTMLElement>(selector);
            if (!el) continue;
            const fixed = 'maximized' in el.dataset;

            return {
                el,
                min,
                edges: fixed
                    ? ''
                    : edgesAt(
                          boundsOf(el),
                          event.clientX,
                          event.clientY,
                          FRAME,
                      ),
                onTitle: !!target.closest(title) && !target.closest(CONTROLS),
            };
        }

        return null;
    };

    const showCursor = (edges: Edges) => {
        const cursor =
            { n: 'ns', s: 'ns', e: 'ew', w: 'ew', ne: 'nesw', sw: 'nesw' }[
                edges
            ] ?? (edges ? 'nwse' : '');
        if (cursor) root.dataset.w95Cursor = cursor;
        else delete root.dataset.w95Cursor;
    };

    useEventListener(defaultDocument, 'pointerdown', (event: PointerEvent) => {
        if (grab && grab.pointer !== event.pointerId) return; // a second finger
        const hit = event.button === 0 ? under(event) : null;
        if (!hit) return;
        options.pressed?.(hit.el);
        if (!hit.edges && !hit.onTitle) return;
        grab = {
            ...hit,
            pointer: event.pointerId,
            from: boundsOf(hit.el),
            x: event.clientX,
            y: event.clientY,
            moving: false,
        };
        root.dataset.w95Drag = '';
        if (hit.edges) event.preventDefault();
    });
    useEventListener(defaultDocument, 'pointermove', (event: PointerEvent) => {
        if (!grab) {
            if (event.buttons === 0 && event.pointerType === 'mouse') {
                showCursor(under(event)?.edges ?? '');
            }

            return;
        }
        // A second finger, or a page script that sends movements of its own, must not pull the window along.
        if (event.pointerId !== grab.pointer) return;
        // Let go where the page could not see it.
        if (event.buttons === 0) return drop();
        const dx = event.clientX - grab.x;
        const dy = event.clientY - grab.y;
        if (!grab.moving) {
            if (Math.hypot(dx, dy) < SLACK) return;
            grab.moving = true;
            if ('maximized' in grab.el.dataset && options.loosen) {
                // It shrinks towards the pointer, which stays on the same part of the title.
                const size = options.loosen(grab.el);
                const part = (grab.x - grab.from.x) / grab.from.w;
                grab.from = { ...size, x: grab.x - part * size.w, y: 0 };
            }
        }
        placeWindow(
            grab.el,
            grab.edges
                ? resizeRect(
                      grab.from,
                      grab.edges,
                      dx,
                      dy,
                      grab.min,
                      options.desk(grab.el),
                  )
                : moveRect(grab.from, dx, dy, options.desk(grab.el)),
        );
    });
    function drop() {
        const dropped = grab;
        grab = null;
        delete root.dataset.w95Drag;
        showCursor('');
        if (dropped?.moving) {
            options.dropped?.(dropped.el, boundsOf(dropped.el));
        }
    }
    useEventListener(
        defaultDocument,
        ['pointerup', 'pointercancel'],
        (event: PointerEvent) => event.pointerId === grab?.pointer && drop(),
    );
    useEventListener(defaultDocument, 'dblclick', (event: MouseEvent) => {
        const hit = under(event);
        if (hit?.onTitle && !hit.edges) options.titleDoubleClicked?.(hit.el);
    });
    onBeforeUnmount(drop);
}
