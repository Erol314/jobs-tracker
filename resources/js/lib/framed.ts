import type { Activity } from '@/composables/useActivity';
import type { PageChange } from '@/lib/pageApp';

// The Windows 95 desktop shows further pages in windows of their own, each an iframe with the whole app in it. Such a
// page draws only itself; its frame, the Start menu and Clippy belong to the desktop. The two talk with messages.

/** Whether this page is inside such a window. */
export const framed = typeof window !== 'undefined' && !!window.frameElement;

export type DesktopMessage =
    /** From a page: what its title bar should say. */
    | { kind: 'page'; title: string; url: string }
    /** From a page: it was clicked. */
    | { kind: 'front' }
    /** From a page: it changed something the other windows may show. */
    | { kind: 'changed' }
    /** From the desktop, which alone asks the server what runs in the background. */
    | { kind: 'activity'; activity: Activity }
    /** From the desktop: something you may show has changed. */
    | { kind: 'reload' }
    /** From the desktop: Clippy changed how pages look or work. */
    | { kind: 'changes' }
    /** From Clippy, to the page in front: do this once. */
    | { kind: 'run'; change: Pick<PageChange, 'title' | 'js' | 'overlay'> }
    /** From Settings, to the desktop: play this saved effect. */
    | { kind: 'start'; id: number; event: string };

export const tell = (to: Window | null | undefined, message: DesktopMessage) =>
    to?.postMessage(message, window.location.origin);

/** Tells every page that is open in a window on this desktop. */
export const tellFrames = (message: DesktopMessage) => {
    for (let i = 0; i < window.length; i++) tell(window[i], message);
};

/** Only messages from this app's own pages count. */
export const heard = (event: MessageEvent): DesktopMessage | null =>
    event.origin === window.location.origin &&
    typeof event.data?.kind === 'string'
        ? (event.data as DesktopMessage)
        : null;

let front: HTMLIFrameElement | null = null;
export const setFrontFrame = (frame: HTMLIFrameElement | null) => {
    front = frame;
};
/** The page the owner is looking at: the one in the window in front, or this one. */
export const frontPage = (): Window => front?.contentWindow ?? window;
