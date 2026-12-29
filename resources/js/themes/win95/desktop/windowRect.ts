// The arithmetic of moving and resizing a window, for the Windows 95 theme.

export type Rect = { x: number; y: number; w: number; h: number };
export type Size = { w: number; h: number };
/** The screen without the taskbar. Windows stay right of "left": there the side panel is pinned. */
export type Desk = Size & { left?: number };
/** The sides being pulled: "e", "nw"… or "" for none. */
export type Edges = string;

/** What must stay on the desktop, so a window can always be grabbed again. */
const REACH = 80;
export const TITLE_HEIGHT = 26;

const clamp = (value: number, low: number, high: number) =>
    Math.max(low, Math.min(value, high));

/** This far from a corner, both of its sides are pulled. */
const CORNER = 14;

/** Which sides of the window a point on its frame would pull; none away from the frame. */
export const edgesAt = (
    r: Rect,
    x: number,
    y: number,
    frame: number,
): Edges => {
    const [left, top, right, bottom] = [
        x - r.x,
        y - r.y,
        r.x + r.w - x,
        r.y + r.h - y,
    ];
    const nearest = Math.min(left, top, right, bottom);
    if (nearest < 0 || nearest > frame) return '';
    const side = (distance: number) =>
        distance <= frame || (nearest <= frame && distance <= CORNER);
    const vertical = side(top) ? 'n' : side(bottom) ? 's' : '';
    const horizontal = side(left) ? 'w' : side(right) ? 'e' : '';

    return vertical + horizontal;
};

/** Never above the desktop or behind the taskbar, where the title bar could not be reached. */
export const moveRect = (
    r: Rect,
    dx: number,
    dy: number,
    desk: Desk,
): Rect => ({
    ...r,
    x: clamp(r.x + dx, desk.left || REACH - r.w, desk.w - REACH),
    y: clamp(r.y + dy, 0, desk.h - TITLE_HEIGHT),
});

export const resizeRect = (
    r: Rect,
    edges: Edges,
    dx: number,
    dy: number,
    min: Size,
    desk: Desk,
): Rect => {
    const next = { ...r };
    if (edges.includes('e')) {
        next.w = clamp(r.w + dx, min.w, Math.max(min.w, desk.w - r.x));
    }
    if (edges.includes('s')) {
        next.h = clamp(r.h + dy, min.h, Math.max(min.h, desk.h - r.y));
    }
    if (edges.includes('w')) {
        const low = Math.min(desk.left ?? 0, r.x);
        next.x = clamp(r.x + dx, low, r.x + r.w - min.w);
        next.w = r.x + r.w - next.x;
    }
    if (edges.includes('n')) {
        next.y = clamp(r.y + dy, 0, r.y + r.h - min.h);
        next.h = r.y + r.h - next.y;
    }

    return next;
};

/** A remembered window on today's screen, which may be smaller. */
export const fitRect = (r: Rect, desk: Desk): Rect =>
    moveRect(
        {
            ...r,
            w: Math.min(r.w, desk.w - (desk.left ?? 0)),
            h: Math.min(r.h, desk.h),
        },
        0,
        0,
        desk,
    );

/** The box between two corners, whichever way it was drawn. */
export const rectBetween = (
    a: { x: number; y: number },
    b: { x: number; y: number },
): Rect => ({
    x: Math.min(a.x, b.x),
    y: Math.min(a.y, b.y),
    w: Math.abs(a.x - b.x),
    h: Math.abs(a.y - b.y),
});

export const touching = (a: Rect, b: Rect): boolean =>
    a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h;
