<script setup lang="ts">
import {
    defaultDocument,
    defaultWindow,
    useEventListener,
    useLocalStorage,
    usePreferredReducedMotion,
} from '@vueuse/core';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    ref,
    useTemplateRef,
    watch,
} from 'vue';
import ClippyArt from '@/components/clippy/ClippyArt.vue';
import type { Flight, Room } from '@/lib/clippyMotion';
import {
    atRest,
    fly,
    isStill,
    pulledTo,
    shakeMeter,
    step,
} from '@/lib/clippyMotion';
import type { Face, Mood, Situation } from '@/lib/clippyMoods';
import { FACES, gazeOf, moodFor } from '@/lib/clippyMoods';

/** Clippy himself: he looks around, shows how he feels, and can be picked up, swung about and thrown. */
const props = defineProps<
    Pick<Situation, 'alarmed' | 'paused' | 'answer' | 'typing' | 'trouble'> & {
        open: boolean;
    }
>();
const emit = defineEmits<{ press: []; moved: [] }>();

const EDGE = 4;
/** A press that moves less than this is a click. */
const SLACK = 5;
/** Pixels per millisecond: let go faster than this, he flies on. */
const THROW = 0.45;
const FAST = 1.6;
const NEAR = 130;
/** Kept as a distance from the corner, so he stays in it when the browser window changes size. */
const HOME = { right: 16, bottom: 12 };

const el = useTemplateRef('el');
const art = useTemplateRef('art');
const spot = useLocalStorage('clippy-spot', HOME, { initOnMounted: true });
const reduced = usePreferredReducedMotion();
const calmly = () => reduced.value === 'reduce';

// Moods.
const feeling = ref<Mood | null>(null);
const held = ref(false);
const fast = ref(false);
const near = ref(false);
const still = ref(0);
const quip = ref('');
/** Which way the bubble opens, to stay on the screen. */
const quipSide = ref('right-0 bottom-full mb-1');
let feelingTimer: ReturnType<typeof setTimeout> | undefined;
let quipTimer: ReturnType<typeof setTimeout> | undefined;

const feel = (mood: Mood, ms = 2600) => {
    clearTimeout(feelingTimer);
    feeling.value = mood;
    feelingTimer = setTimeout(() => (feeling.value = null), ms);
    if (mood === 'happy' || mood === 'proud') hop();
};
const say = (...lines: string[]) => {
    clearTimeout(quipTimer);
    const box = el.value?.getBoundingClientRect();
    if (box) {
        const left = box.left < window.innerWidth / 2;
        quipSide.value = `${left ? 'left-0' : 'right-0'} ${box.top < 70 ? 'top-full mt-1' : 'bottom-full mb-1'}`;
    }
    quip.value = lines[Math.floor(Math.random() * lines.length)] ?? '';
    quipTimer = setTimeout(() => (quip.value = ''), 1900);
};
const mood = computed<Mood>(() =>
    moodFor({
        ...props,
        feeling: feeling.value,
        held: held.value,
        fast: fast.value,
        near: near.value,
        still: still.value,
    }),
);

// Where he is.
const floor = () =>
    document.querySelector<HTMLElement>('[data-slot=taskbar]')?.offsetHeight ??
    0;
const room = (): Room => ({
    left: EDGE,
    top: EDGE,
    right: document.documentElement.clientWidth - el.value!.offsetWidth - EDGE,
    bottom: window.innerHeight - floor() - el.value!.offsetHeight - EDGE,
});
const put = (x: number, y: number) => {
    if (!el.value) return;
    const { offsetWidth: w, offsetHeight: h, style } = el.value;
    style.right = `${document.documentElement.clientWidth - w - x}px`;
    style.bottom = `${window.innerHeight - h - y}px`;
    emit('moved');
};
/** To his saved place, or as near to it as the browser window allows. */
const settle = () => {
    if (!el.value || held.value || flight) return;
    const { offsetWidth: w, offsetHeight: h } = el.value;
    const { left, top, right, bottom } = room();
    const x = document.documentElement.clientWidth - w - spot.value.right;
    const y = window.innerHeight - h - spot.value.bottom;
    put(Math.max(left, Math.min(right, x)), Math.max(top, Math.min(bottom, y)));
};
const keep = () => {
    if (!el.value) return;
    const box = el.value.getBoundingClientRect();
    spot.value = {
        right: Math.round(document.documentElement.clientWidth - box.right),
        bottom: Math.round(window.innerHeight - box.bottom),
    };
};

// One clock for everything that moves; it stops when all is still.
let body = atRest();
let face: Face = { ...FACES.calm };
let gaze: [number, number] = [0, 0];
let glance: [number, number] | null = null;
let pointer: { x: number; y: number } | null = null;
let v = { x: 0, y: 0 };
let movedAt = 0;
let flight: Flight | null = null;
let jump = { y: 0, v: 0 };
let blinkAt = 0;
let frame = 0;
let before = 0;

const wake = () => {
    if (frame || !el.value) return;
    before = performance.now();
    frame = requestAnimationFrame(tick);
};
const hop = () => {
    if (calmly() || jump.y > 0) return;
    jump = { y: 0.01, v: 0.24 };
    body.vStretch += 2.5;
    wake();
};

const lookAt = (seconds: number): [number, number] => {
    const speed = Math.hypot(v.x, v.y);
    if ((held.value || flight) && speed > 0.15) {
        return [v.x / Math.max(speed, 0.6), v.y / Math.max(speed, 0.6)];
    }
    const own = gazeOf(mood.value, calmly() ? 0 : seconds) ?? glance;
    if (own) return own;
    if (!pointer || !el.value) return [0, 0.1];
    const box = el.value.getBoundingClientRect();
    const dx = pointer.x - (box.left + box.width / 2);
    const dy = pointer.y - (box.top + box.height * 0.32);
    const far = Math.hypot(dx, dy) || 1;
    const turn = Math.min(1, far / 90);

    return [(dx / far) * turn, (dy / far) * turn];
};

function tick(now: number) {
    const ms = Math.min(60, Math.max(1, now - before));
    before = now;
    let busy = false;

    if (held.value && now - movedAt > 40) {
        const slower = Math.exp(-ms / 70); // the hand has stopped
        v = { x: v.x * slower, y: v.y * slower };
    }
    if (flight) {
        const next = fly(flight, room(), ms);
        flight = next;
        v = { x: next.vx, y: next.vy };
        put(next.x, next.y);
        if (next.hit > 0.3) {
            body.vStretch -= Math.min(9, next.hit * 5);
            body.vLean +=
                Math.sign(next.vx || 1) * Math.min(420, next.hit * 190);
            if (next.hit > 1.5) say('Ouch!', 'Boing!', 'Oof!');
        }
        if (Math.hypot(next.vx, next.vy) < 0.03) {
            flight = null;
            v = { x: 0, y: 0 };
            keep();
        }
        busy = true;
    }
    const speed = Math.hypot(v.x, v.y);
    fast.value = speed > (fast.value ? 0.7 : FAST);

    if (!calmly()) {
        body = step(body, pulledTo(v.x, v.y), ms);
        if (jump.y > 0) {
            jump.v -= 0.0012 * ms;
            jump.y += jump.v * ms;
            if (jump.y <= 0) {
                body.vStretch -= 3.5; // lands on his feet
                jump = { y: 0, v: 0 };
            }
        }
    }

    const seconds = now / 1000;
    const wanted = FACES[mood.value];
    const near1 = calmly() ? 1 : 1 - Math.exp(-ms / 75);
    let off = 0;
    for (const part of Object.keys(face) as (keyof Face)[]) {
        const gap = wanted[part] - face[part];
        face[part] += gap * near1;
        off = Math.max(off, Math.abs(gap));
    }
    const [x, y] = lookAt(seconds);
    const quick = calmly() ? 1 : 1 - Math.exp(-ms / 55);
    off = Math.max(off, Math.abs(x - gaze[0]), Math.abs(y - gaze[1]));
    gaze = [gaze[0] + (x - gaze[0]) * quick, gaze[1] + (y - gaze[1]) * quick];
    const part = (now - blinkAt) / 170;
    const blink = part >= 0 && part <= 1 ? 1 - Math.abs(part * 2 - 1) : 0;

    art.value?.draw({
        face,
        gaze,
        body,
        held: held.value || !!flight,
        blink,
        hop: jump.y,
        clock: calmly() ? 0 : seconds,
    });

    busy ||=
        held.value ||
        off > 0.01 ||
        !isStill(body) ||
        jump.y > 0 ||
        blink > 0 ||
        (!calmly() &&
            (face.arm > 0.02 ||
                ['thinking', 'working', 'dizzy'].includes(mood.value)));
    if (!busy) before = 0;
    frame = busy ? requestAnimationFrame(tick) : 0;
}
// A new question: whatever he felt about the last one is over.
watch(
    () => props.answer,
    (now) => {
        if (now) feeling.value = null;
    },
);
watch(mood, (now, was) => {
    wake();
    if (was === 'asleep' && now === 'curious') say('Huh? I was awake!');
});

// Now and then he blinks, or looks somewhere else.
let lifeTimer: ReturnType<typeof setTimeout> | undefined;
const live = () => {
    lifeTimer = setTimeout(
        () => {
            if (
                !defaultDocument?.hidden &&
                mood.value !== 'asleep' &&
                !calmly()
            ) {
                blinkAt = performance.now();
                glance =
                    mood.value === 'calm' && !calmly() && Math.random() < 0.35
                        ? [Math.random() * 1.6 - 0.8, Math.random() - 0.5]
                        : null;
                wake();
            }
            live();
        },
        2200 + Math.random() * 3800,
    );
};
const boredom = setInterval(() => {
    if (!defaultDocument?.hidden) still.value += 15;
}, 15_000);

useEventListener(
    defaultDocument,
    'pointermove',
    (event: PointerEvent) => {
        pointer = { x: event.clientX, y: event.clientY };
        glance = null;
        if (still.value) still.value = 0;
        if (!el.value || held.value) return;
        const box = el.value.getBoundingClientRect();
        near.value =
            Math.hypot(
                pointer.x - (box.left + box.width / 2),
                pointer.y - (box.top + box.height / 2),
            ) < NEAR;
        if (mood.value !== 'asleep') wake();
    },
    { passive: true },
);
useEventListener(defaultDocument, 'keydown', () => (still.value = 0));
useEventListener(defaultWindow, 'resize', settle);

// Picking him up.
let grab: { x: number; y: number; left: number; top: number } | null = null;
let dragged = false;
let lastMove = { x: 0, y: 0, at: 0 };
let shaken = shakeMeter();
let pokes: number[] = [];

const down = (event: PointerEvent) => {
    if (event.button !== 0 || !el.value) return;
    const box = el.value.getBoundingClientRect();
    grab = {
        x: event.clientX,
        y: event.clientY,
        left: box.left,
        top: box.top,
    };
    dragged = false;
    flight = null;
    lastMove = { x: event.clientX, y: event.clientY, at: event.timeStamp };
    shaken = shakeMeter();
    (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
};
const drag = (event: PointerEvent) => {
    if (!grab) return;
    const dx = event.clientX - grab.x;
    const dy = event.clientY - grab.y;
    if (!dragged) {
        if (Math.hypot(dx, dy) < SLACK) return;
        dragged = held.value = true;
        if (Math.random() < 0.5) say('Whoa!', 'Up we go!', 'Hey, careful!');
    }
    const ms = Math.max(1, event.timeStamp - lastMove.at);
    const part = Math.min(1, ms / 30); // evens out a jittery hand
    v = {
        x: v.x + ((event.clientX - lastMove.x) / ms - v.x) * part,
        y: v.y + ((event.clientY - lastMove.y) / ms - v.y) * part,
    };
    lastMove = { x: event.clientX, y: event.clientY, at: event.timeStamp };
    movedAt = performance.now();
    if (shaken(v.x, event.timeStamp)) {
        feel('dizzy', 3200);
        say('Everything is spinning…', 'Stop shaking me!', 'I feel bent.');
    }
    const { left, top, right, bottom } = room();
    put(
        Math.max(left, Math.min(right, grab.left + dx)),
        Math.max(top, Math.min(bottom, grab.top + dy)),
    );
    wake();
};
const drop = (event: PointerEvent) => {
    if (!grab) return;
    grab = null;
    if (!held.value) return;
    held.value = false;
    const speed = Math.hypot(v.x, v.y);
    if (event.timeStamp - lastMove.at < 60 && speed > THROW && !calmly()) {
        const box = el.value!.getBoundingClientRect();
        flight = { x: box.left, y: box.top, vx: v.x, vy: v.y };
        if (speed > FAST) say('Wheee!', 'I can fly!', 'Aaaah!');
    } else {
        v = { x: 0, y: 0 };
        keep();
    }
    wake();
};
const press = (event: MouseEvent) => {
    if (dragged && event.detail > 0) return; // the end of a drag is no click; a key press (0) is
    const now = Date.now();
    pokes = [...pokes.filter((at) => now - at < 1800), now];
    if (pokes.length > 3) {
        feel('annoyed', 3000);
        say('Hey! That was my eye.', 'Stop poking me!', 'Do I click you?');
        pokes = [];
    }
    emit('press');
};
const nudge = (event: KeyboardEvent) => {
    const way = {
        ArrowLeft: [-1, 0],
        ArrowRight: [1, 0],
        ArrowUp: [0, -1],
        ArrowDown: [0, 1],
    }[event.key];
    if (!way || !el.value) return;
    event.preventDefault();
    const box = el.value.getBoundingClientRect();
    const { left, top, right, bottom } = room();
    put(
        Math.max(left, Math.min(right, box.left + way[0]! * 24)),
        Math.max(top, Math.min(bottom, box.top + way[1]! * 24)),
    );
    body.vBend -= way[0]! * 220;
    body.vStretch += way[1]! * -2;
    keep();
    wake();
};

onMounted(() => {
    settle();
    live();
    feel('happy', 1600); // hello
});
onBeforeUnmount(() => {
    cancelAnimationFrame(frame);
    clearTimeout(lifeTimer);
    clearTimeout(feelingTimer);
    clearTimeout(quipTimer);
    clearInterval(boredom);
});
defineExpose({
    feel,
    say,
    settle,
    focus: () => el.value?.querySelector('button')?.focus(),
    box: () => el.value?.getBoundingClientRect() ?? null,
});
</script>

<template>
    <!-- Its place is written on the element by put(). -->
    <div ref="el" class="fixed right-4 bottom-3 z-30" data-slot="clippy-figure">
        <p
            v-if="quip && !open"
            :class="[
                'pointer-events-none absolute w-max max-w-44 rounded-lg border bg-popover px-2.5 py-1',
                'text-center text-xs text-popover-foreground shadow-md',
                quipSide,
            ]"
            data-slot="clippy-quip"
        >
            {{ quip }}
        </p>
        <button
            type="button"
            :class="[
                'block cursor-grab touch-none rounded-xl outline-none select-none',
                'focus-visible:ring-[3px] focus-visible:ring-ring active:cursor-grabbing',
            ]"
            :aria-expanded="open"
            :title="
                held
                    ? undefined
                    : open
                      ? 'Close the chat'
                      : 'Ask Clippy, or drag him'
            "
            :aria-label="open ? 'Close the chat with Clippy' : 'Ask Clippy'"
            data-slot="clippy-face"
            data-test="clippy-face"
            @pointerdown="down"
            @pointermove="drag"
            @pointerup="drop"
            @pointercancel="drop"
            @click="press"
            @keydown="nudge"
        >
            <ClippyArt ref="art" class="h-26 w-auto" :mood="mood" />
        </button>
    </div>
</template>
