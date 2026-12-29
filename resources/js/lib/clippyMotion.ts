// How Clippy's wire moves: it swings, bends and stretches with the hand that drags it, and springs back.

export type Point = { x: number; y: number };

/** The clip stands in a box this big. The wire is held at the top and stands on its lower end. */
export const BOX = { w: 120, h: 176 };
const TOP = 14;
const BOTTOM = 168;

const arc = (cx: number, cy: number, r: number, from: number, to: number) =>
    Array.from({ length: 9 }, (_, i) => {
        const angle = ((from + ((to - from) * i) / 8) * Math.PI) / 180;

        return { x: cx + r * Math.cos(angle), y: cy + r * Math.sin(angle) };
    });
const line = (x: number, from: number, to: number) =>
    Array.from({ length: 7 }, (_, i) => ({
        x,
        y: from + ((to - from) * i) / 6,
    }));

/** A real paperclip: one wire, from the end inside, round the small loop, over the top, round the big loop. */
const WIRE: Point[] = [
    ...line(48, 70, 120),
    ...arc(61, 122, 13, 180, 0),
    ...line(74, 120, 42),
    ...arc(53, 38, 21, 0, -180),
    ...line(32, 42, 136),
    ...arc(60, 139, 28, 180, 0),
    ...line(88, 136, 82),
];
/** The loose end, from here up, is also his arm. */
const ARM_FROM = 124;
const armStart = WIRE.length - 7;

export type Pose = {
    /** Degrees he leans; the grip or his feet stay where they are. */
    lean: number;
    /** Pixels the far end trails behind. */
    bend: number;
    /** 1 is normal, more is long and thin. */
    stretch: number;
};
export type Body = Pose & { vLean: number; vBend: number; vStretch: number };

export const atRest = (): Body => ({
    lean: 0,
    bend: 0,
    stretch: 1,
    vLean: 0,
    vBend: 0,
    vStretch: 0,
});

const within = (n: number, low: number, high: number) =>
    Math.min(high, Math.max(low, n));

/** How far sideways a point at this height goes. Held at the top the feet trail; standing, the head sways. */
export const sway = (y: number, bend: number, held: boolean): number => {
    const down = within((y - TOP) / (BOTTOM - TOP), 0, 1);

    return bend * (held ? down ** 2 : (1 - down) ** 2);
};

/** The wire as an SVG path, bent, with the arm out (0 to 1) and waving. */
export const wirePath = (
    bend: number,
    held: boolean,
    arm = 0,
    wave = 0,
): string =>
    WIRE.map(({ x, y }, i) => {
        const up =
            i >= armStart ? within((ARM_FROM - y) / (ARM_FROM - 82), 0, 1) : 0;
        const out = arm * up ** 1.4;

        const aside = sway(y, bend, held) + out * (20 + wave * 7);

        return `${i ? 'L' : 'M'}${(x + aside).toFixed(1)} ${(y - out * 5).toFixed(1)}`;
    }).join('');

/** Where the hand's movement (pixels per millisecond) pulls him to. */
export const pulledTo = (vx: number, vy: number): Pose => ({
    lean: within(vx * 16, -42, 42),
    bend: within(-vx * 22, -46, 46),
    stretch: within(1 + Math.abs(vy) * 0.12 - Math.abs(vx) * 0.03, 0.86, 1.32),
});

const STIFF = { lean: 130, bend: 210, stretch: 260 };
const DAMP = { lean: 8, bend: 9, stretch: 13 };

/** One moment further. Loose springs: he overshoots and wobbles before he is still. */
export const step = (body: Body, target: Pose, ms: number): Body => {
    const next = { ...body };
    // In small steps, so that a slow computer does not make him explode.
    const parts = Math.max(1, Math.ceil(Math.min(ms, 100) / 8));
    const dt = Math.min(ms, 100) / parts / 1000;
    for (let i = 0; i < parts; i++) {
        next.vLean +=
            ((target.lean - next.lean) * STIFF.lean - next.vLean * DAMP.lean) *
            dt;
        next.lean += next.vLean * dt;
        next.vBend +=
            ((target.bend - next.bend) * STIFF.bend - next.vBend * DAMP.bend) *
            dt;
        next.bend += next.vBend * dt;
        next.vStretch +=
            ((target.stretch - next.stretch) * STIFF.stretch -
                next.vStretch * DAMP.stretch) *
            dt;
        next.stretch = within(next.stretch + next.vStretch * dt, 0.6, 1.5);
    }

    return next;
};

export const isStill = (b: Body): boolean =>
    Math.abs(b.lean) < 0.1 &&
    Math.abs(b.bend) < 0.1 &&
    Math.abs(b.stretch - 1) < 0.002 &&
    Math.abs(b.vLean) + Math.abs(b.vBend) < 0.6 &&
    Math.abs(b.vStretch) < 0.01;

export type Flight = Point & { vx: number; vy: number };
export type Room = { left: number; top: number; right: number; bottom: number };

/** Let go at speed, he flies on, slower and slower, and bounces off the edges. `hit` is how hard he hit one. */
export const fly = (
    f: Flight,
    room: Room,
    ms: number,
): Flight & { hit: number } => {
    const slower = Math.exp(-ms / 320);
    let { vx, vy } = f;
    let x = f.x + vx * ms;
    let y = f.y + vy * ms;
    let hit = 0;
    if (x < room.left || x > room.right) {
        hit = Math.abs(vx);
        x = within(x, room.left, room.right);
        vx *= -0.6;
    }
    if (y < room.top || y > room.bottom) {
        hit = Math.max(hit, Math.abs(vy));
        y = within(y, room.top, room.bottom);
        vy *= -0.6;
    }

    return { x, y, vx: vx * slower, vy: vy * slower, hit };
};

/** Shaken: the hand turned round this often within this time. */
const TURNS = 4;
const TURNS_WITHIN = 1400;

export const shakeMeter = () => {
    let turns: number[] = [];
    let way = 0;

    return (vx: number, now: number): boolean => {
        const to = Math.abs(vx) > 0.5 ? Math.sign(vx) : 0;
        if (to && way && to !== way) turns.push(now);
        if (to) way = to;
        turns = turns.filter((at) => now - at < TURNS_WITHIN);
        if (turns.length < TURNS) return false;
        turns = [];

        return true;
    };
};
