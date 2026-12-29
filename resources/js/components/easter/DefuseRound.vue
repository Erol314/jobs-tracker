<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { defaultDocument, defaultWindow, useEventListener } from '@vueuse/core';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    useTemplateRef,
    watch,
} from 'vue';
import { board } from '@/routes';

/**
 * Easter egg: type "valorant" anywhere. A last-round clutch against a planted rejection, in the spirit of the game:
 * hold to defuse, and once half is done it stays done. All art and words are this app's own.
 */
const emit = defineEmits<{ close: [] }>();

const ROUND = 30;
const DEFUSE = 6;
const feed = [
    { at: 0, who: 'You', what: 'Blank page' },
    { at: 4, who: 'Recruiter', what: 'Your weekend' },
    { at: 8, who: 'You', what: 'Impostor syndrome' },
    { at: 13, who: 'Seven-step process', what: 'Your patience' },
    { at: 18, who: 'You', what: 'Whiteboard riddle' },
];

const state = ref<'playing' | 'won' | 'lost'>('playing');
const left = ref(ROUND);
const progress = ref(0); // seconds of defusing done
const half = ref(false);
const holding = ref(false);
const button = useTemplateRef('button');
const root = useTemplateRef('root');

const clock = computed(
    () => `0:${String(Math.ceil(left.value)).padStart(2, '0')}`,
);
const kills = computed(() =>
    feed.filter((k) => ROUND - left.value >= k.at).slice(-3),
);

let frame = 0;
let before = 0;
const step = (now: number) => {
    const seconds = Math.min(0.1, (now - before) / 1000);
    before = now;
    left.value = Math.max(0, left.value - seconds);
    if (holding.value) {
        progress.value = Math.min(DEFUSE, progress.value + seconds);
        if (progress.value >= DEFUSE / 2) half.value = true;
    }
    if (progress.value >= DEFUSE) state.value = 'won';
    else if (left.value <= 0) state.value = 'lost';
    else frame = requestAnimationFrame(step);
};
// The button that had the focus is gone when the round ends, or starts again.
watch(state, async () => {
    await nextTick();
    root.value?.querySelector<HTMLElement>('.action')?.focus();
});
const play = () => {
    cancelAnimationFrame(frame);
    state.value = 'playing';
    left.value = ROUND;
    progress.value = 0;
    half.value = holding.value = false;
    before = performance.now();
    frame = requestAnimationFrame(step);
};
const hold = () => {
    if (state.value === 'playing') holding.value = true;
};
const release = () => {
    if (!holding.value) return;
    holding.value = false;
    if (state.value === 'playing') progress.value = half.value ? DEFUSE / 2 : 0;
};

const focusedBefore = defaultDocument?.activeElement as HTMLElement | null;
onMounted(() => {
    button.value?.focus();
    play();
});
onBeforeUnmount(() => {
    cancelAnimationFrame(frame);
    focusedBefore?.focus?.();
});

const isHold = (event: KeyboardEvent) =>
    state.value === 'playing' &&
    (event.key.toLowerCase() === 'f' ||
        (event.key === ' ' && event.target === button.value));
/** Tab goes round inside, as in any dialog. */
const keepInside = (event: KeyboardEvent) => {
    const all = [...(root.value?.querySelectorAll('button') ?? [])];
    const at = all.indexOf(document.activeElement as HTMLButtonElement);
    const next = at + (event.shiftKey ? -1 : 1);
    if (at !== -1 && all[next]) return;
    event.preventDefault();
    all.at(event.shiftKey ? -1 : 0)?.focus();
};
useEventListener(defaultDocument, 'keydown', (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
        emit('close');
    } else if (event.key === 'Tab') {
        keepInside(event);
    } else if (isHold(event)) {
        event.preventDefault();
        hold();
    }
});
useEventListener(defaultDocument, 'keyup', (event: KeyboardEvent) => {
    if (event.key.toLowerCase() === 'f' || event.key === ' ') release();
});
useEventListener(
    defaultWindow,
    ['blur', 'pointerup', 'pointercancel'],
    release,
);

const toBoard = () => {
    emit('close');
    router.visit(board());
};
</script>

<template>
    <div
        ref="root"
        class="egg"
        role="dialog"
        aria-modal="true"
        aria-label="Defuse the rejection"
        data-test="defuse-round"
    >
        <button
            type="button"
            class="close"
            aria-label="Leave the round"
            @click="emit('close')"
        >
            Esc
        </button>

        <ul class="feed" aria-hidden="true">
            <li
                v-for="k in kills"
                :key="k.at"
                :class="{ you: k.who === 'You' }"
            >
                <b>{{ k.who }}</b><i />{{ k.what }}
            </li>
        </ul>

        <div class="score" aria-hidden="true">
            <span class="us">{{ state === 'won' ? 13 : 12 }}</span>
            <span class="clock" :class="{ late: left < 10 }">{{ clock }}</span>
            <span class="them">{{ state === 'lost' ? 13 : 12 }}</span>
        </div>

        <template v-if="state === 'playing'">
            <p class="banner">Rejection planted</p>
            <svg class="device" viewBox="0 0 120 120" aria-hidden="true">
                <path
                    d="M60 6l40 22v64l-40 22-40-22V28z"
                    fill="#16242f"
                    stroke="#ece8e1"
                    stroke-width="2"
                />
                <path
                    class="core"
                    d="M60 30l22 30-22 30-22-30z"
                    fill="#ff4655"
                />
                <path
                    d="M60 6v24M60 90v24M20 28l25 22M100 92L75 70M100 28L75 50M20 92l25-22"
                    stroke="#ece8e1"
                    stroke-width="2"
                />
            </svg>
            <div
                class="bar"
                role="progressbar"
                aria-label="Defusing"
                :aria-valuenow="Math.round((100 * progress) / DEFUSE)"
            >
                <span :style="{ width: `${(100 * progress) / DEFUSE}%` }" />
            </div>
            <button
                ref="button"
                type="button"
                class="action"
                @pointerdown="hold"
                @contextmenu.prevent
            >
                {{ holding ? 'Defusing…' : 'Hold to defuse' }}
            </button>
            <p class="small">
                Hold the button, or F. Get half-way and it stays half done.
            </p>
        </template>

        <template v-else>
            <p class="banner big" :class="state" role="status">
                {{ state === 'won' ? 'Clutch' : 'Boom' }}
            </p>
            <p class="line">
                {{
                    state === 'won'
                        ? 'Rejection defused. Match point is yours: +3,000 credits for a shield and a cover letter.'
                        : 'It went off. Save this round, full buy on the next application.'
                }}
            </p>
            <div class="row">
                <button type="button" class="action" @click="toBoard">
                    Back to the board
                </button>
                <button type="button" class="action plain" @click="play">
                    One more round
                </button>
            </div>
        </template>
    </div>
</template>

<style scoped>
.egg {
    position: fixed;
    inset: 0;
    z-index: 60;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 1.25rem;
    padding: 5rem 1rem 1rem;
    overflow: auto;
    color: #ece8e1;
    background:
        linear-gradient(
            115deg,
            transparent 0 62%,
            rgb(255 70 85 / 16%) 62% 74%,
            transparent 74%
        ),
        #0f1923;
    text-align: center;
}
.close,
.score,
.feed {
    position: absolute;
    top: 1rem;
}
.close {
    left: 1rem;
    padding: 0.35rem 0.9rem;
    border: 1px solid rgb(236 232 225 / 50%);
    font-size: 0.8rem;
}
.score {
    left: 50%;
    display: flex;
    gap: 1.25rem;
    align-items: center;
    transform: translateX(-50%);
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}
.us {
    color: #5ee0c5;
}
.them {
    color: #ff7b86;
}
.clock {
    min-width: 5rem;
    padding: 0.3rem 1rem;
    background: #22313d;
    clip-path: polygon(0 0, 100% 0, 88% 100%, 12% 100%);
}
.clock.late {
    background: #c22232;
}
.feed {
    top: 4rem;
    right: 1rem;
    display: grid;
    gap: 0.35rem;
    justify-items: end;
    font-size: 0.75rem;
}
.feed li {
    padding: 0.25rem 0.7rem;
    background: rgb(194 34 50 / 45%);
    clip-path: polygon(8px 0, 100% 0, 100% 100%, 0 100%);
}
.feed li.you {
    background: rgb(20 120 105 / 60%);
}
.feed i {
    display: inline-block;
    width: 1.1rem;
    height: 2px;
    margin: 0 0.5rem;
    vertical-align: middle;
    background: currentcolor;
}
.banner {
    font-size: clamp(1.75rem, 6vw, 3.25rem);
    font-weight: 800;
    letter-spacing: 0.08em;
    line-height: 1;
    text-transform: uppercase;
}
.banner.big {
    font-size: clamp(3.5rem, 16vw, 8rem);
    font-style: italic;
}
.banner.won {
    color: #5ee0c5;
}
.banner.lost {
    color: #ff4655;
}
.line {
    max-width: 32rem;
}
.device {
    width: min(11rem, 34vh);
}
.core {
    transform-origin: 60px 60px;
    animation: pulse 1s ease-in-out infinite;
}
.bar {
    position: relative;
    width: min(24rem, 90vw);
    height: 0.75rem;
    background: #22313d;
}
.bar span {
    display: block;
    height: 100%;
    background: #5ee0c5;
}
.bar::after {
    position: absolute;
    inset: -4px auto -4px 50%;
    width: 2px;
    content: '';
    background: #ece8e1;
}
.action {
    padding: 0.85rem 2rem;
    color: #0f1923;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    touch-action: none;
    user-select: none;
    background: #ff4655;
    clip-path: polygon(0 0, 100% 0, 100% 68%, 92% 100%, 0 100%);
}
.action:hover {
    background: #ff6b77;
}
.action.plain {
    background: #ece8e1;
}
.action:focus-visible,
.close:focus-visible {
    outline: 3px solid #5ee0c5;
    outline-offset: -5px;
}
.row {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
    justify-content: center;
}
.small {
    font-size: 0.8rem;
    opacity: 0.8;
}
@keyframes pulse {
    50% {
        transform: scale(0.82);
    }
}
@media (prefers-reduced-motion: reduce) {
    .core {
        animation: none;
    }
}
@media (max-width: 40rem) {
    .feed {
        display: none;
    }
}
</style>
