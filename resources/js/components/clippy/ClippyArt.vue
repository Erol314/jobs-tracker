<script setup lang="ts">
import { onMounted, useId, useTemplateRef } from 'vue';
import type { Pose } from '@/lib/clippyMotion';
import { atRest, BOX, sway, wirePath } from '@/lib/clippyMotion';
import type { Face, Mood } from '@/lib/clippyMoods';
import { FACES } from '@/lib/clippyMoods';

/** The app's own paperclip: a bent steel wire with big eyes and a bow tie. Drawn anew for every frame he moves in. */
defineProps<{ mood: Mood }>();

export type Drawing = {
    face: Face;
    gaze: [number, number];
    body: Pose;
    held: boolean;
    /** 0: open eyes, 1: in the middle of a blink. */
    blink: number;
    /** Height above the ground. */
    hop: number;
    /** Running seconds, for what turns and waves. */
    clock: number;
};

const id = useId();
/** The wire is three lines over each other: its edge, the steel, and the light on it. */
const WIRES = [
    { stroke: '#22323b', 'stroke-width': 12 },
    { stroke: `url(#${id}-steel)`, 'stroke-width': 8.5 },
    {
        stroke: '#fff',
        'stroke-opacity': 0.75,
        'stroke-width': 1.8,
        transform: 'translate(-1.6 -.8)',
    },
];
const EYE_Y = 56;
const EYES = [
    { x: 40, side: 1 },
    { x: 75, side: -1 },
];
const BROW = 'M-14 3Q-6-7 13-2.500Q14 1.500 11 2Q-3-1-12 6Q-15 6-14 3Z';
const TIE =
    'M0 0C-7-8-15-11-19-9C-21-3-21 5-19 10C-14 11-6 7 0 0' +
    'C7-8 15-11 19-9C21-3 21 5 19 10C14 11 6 7 0 0Z';
const SPIRAL = Array.from({ length: 40 }, (_, i) => {
    const angle = i * 0.42;
    const r = 0.6 + i * 0.36;

    return `${i ? 'L' : 'M'}${(r * Math.cos(angle)).toFixed(1)} ${(r * Math.sin(angle)).toFixed(1)}`;
}).join('');

const figure = useTemplateRef('figure');
const shadow = useTemplateRef('shadow');
const tie = useTemplateRef('tie');
const wires = useTemplateRef<SVGPathElement[]>('wires');
const eyes = useTemplateRef<SVGGElement[]>('eyes');
const pupils = useTemplateRef<SVGGElement[]>('pupils');
const spirals = useTemplateRef<SVGPathElement[]>('spirals');
const lids = useTemplateRef<SVGPathElement[]>('lids');
const lowers = useTemplateRef<SVGPathElement[]>('lowers');
const brows = useTemplateRef<SVGPathElement[]>('brows');

const move = (el: Element | null | undefined, transform: string) =>
    el?.setAttribute('transform', transform);

const draw = ({ face, gaze, body, held, blink, hop, clock }: Drawing) => {
    const { bend, lean, stretch } = body;
    const foot = held ? 18 : 168;
    const thin = 1 / Math.sqrt(stretch);
    move(
        figure.value,
        `translate(0 ${(-hop).toFixed(2)}) rotate(${lean.toFixed(2)} 60 ${foot}) ` +
            `translate(60 ${foot}) scale(${thin.toFixed(3)} ${stretch.toFixed(3)}) ` +
            `translate(-60 ${-foot})`,
    );
    shadow.value?.setAttribute(
        'opacity',
        held ? '0' : (0.24 / (1 + hop / 14)).toFixed(3),
    );
    const path = wirePath(bend, held, face.arm, Math.sin(clock * 11));
    wires.value?.forEach((wire) => wire.setAttribute('d', path));
    move(
        tie.value,
        `translate(${(61 + sway(106, bend, held)).toFixed(1)} 106)`,
    );

    const aside = sway(EYE_Y, bend, held);
    const lid = Math.max(face.lid, blink);
    const lower = Math.max(face.lower, (lid - 0.7) * 0.85);
    EYES.forEach(({ x, side }, i) => {
        const at = (x + aside).toFixed(1);
        move(
            eyes.value?.[i],
            `translate(${at} ${EYE_Y}) scale(${face.wide.toFixed(3)})`,
        );
        move(
            pupils.value?.[i],
            `translate(${(gaze[0] * 7 + side * 1.4).toFixed(2)} ${(gaze[1] * 8).toFixed(2)}) ` +
                `scale(${face.pupil.toFixed(3)})`,
        );
        move(
            spirals.value?.[i],
            `rotate(${((clock * 420 * side) % 360).toFixed(1)})`,
        );
        const slant = (face.slant * side).toFixed(1);
        move(
            lids.value?.[i],
            `rotate(${slant}) translate(0 ${(lid * 28 - 20).toFixed(1)})`,
        );
        move(lowers.value?.[i], `translate(0 ${(20 - lower * 38).toFixed(1)})`);
        const up = 24 + face.brow + (side < 0 ? face.lift : 0);
        move(
            brows.value?.[i],
            `translate(${at} ${(EYE_Y - up * face.wide).toFixed(1)}) ` +
                `rotate(${(face.tilt * side).toFixed(1)}) scale(${side} 1)`,
        );
    });
};

onMounted(() =>
    draw({
        face: FACES.calm,
        gaze: [0, 0],
        body: atRest(),
        held: false,
        blink: 0,
        hop: 0,
        clock: 0,
    }),
);
defineExpose({ draw });
</script>

<template>
    <svg
        :viewBox="`0 0 ${BOX.w} ${BOX.h}`"
        fill="none"
        stroke-linecap="round"
        stroke-linejoin="round"
        class="overflow-visible"
        :data-mood="mood"
        aria-hidden="true"
    >
        <defs>
            <linearGradient
                :id="`${id}-steel`"
                gradientUnits="userSpaceOnUse"
                x1="24"
                y1="0"
                x2="98"
                y2="40"
            >
                <stop offset="0" stop-color="#7f95a3" />
                <stop offset=".28" stop-color="#d9e4ea" />
                <stop offset=".5" stop-color="#93a8b5" />
                <stop offset=".74" stop-color="#e4edf1" />
                <stop offset="1" stop-color="#748a98" />
            </linearGradient>
            <radialGradient :id="`${id}-ball`" cx=".42" cy=".36" r=".7">
                <stop offset=".55" stop-color="#fff" />
                <stop offset="1" stop-color="#cfdbe2" />
            </radialGradient>
            <clipPath :id="`${id}-eye`">
                <ellipse rx="17" ry="19.500" />
            </clipPath>
        </defs>

        <ellipse
            ref="shadow"
            cx="60"
            cy="170"
            rx="32"
            ry="4.500"
            fill="#000"
            opacity=".24"
        />
        <g ref="figure">
            <path
                v-for="wire in WIRES"
                :key="wire['stroke-width']"
                ref="wires"
                v-bind="wire"
            />
            <g ref="tie" stroke="#5f1712" stroke-width="2">
                <path :d="TIE" fill="#d8463b" />
                <path
                    d="M-14-4L-7-1M-14 5L-7 2M14-4L7-1M14 5L7 2"
                    stroke-width="1.500"
                />
                <rect
                    x="-5"
                    y="-5"
                    width="10"
                    height="10.500"
                    rx="3"
                    fill="#b9332a"
                />
            </g>
            <g v-for="eye in EYES" :key="eye.x" ref="eyes">
                <g :clip-path="`url(#${id}-eye)`">
                    <ellipse rx="17" ry="19.500" :fill="`url(#${id}-ball)`" />
                    <g ref="pupils" class="pupil">
                        <circle r="8" fill="#14202a" />
                        <circle cx="-2.600" cy="-3.200" r="2.700" fill="#fff" />
                        <circle
                            cx="2.800"
                            cy="3"
                            r="1.200"
                            fill="#fff"
                            opacity=".7"
                        />
                    </g>
                    <path
                        ref="spirals"
                        class="spiral"
                        :d="SPIRAL"
                        stroke="#14202a"
                        stroke-width="2"
                    />
                    <g fill="#a7bac6" stroke="#22323b" stroke-width="2">
                        <path ref="lowers" d="M-34 60V0Q0-13 34 0V60Z" />
                        <path ref="lids" d="M-34-60V0Q0 5 34 0V-60Z" />
                    </g>
                </g>
                <ellipse
                    rx="17"
                    ry="19.500"
                    stroke="#22323b"
                    stroke-width="2.600"
                />
            </g>
            <g class="brows clippy-brows">
                <path v-for="eye in EYES" :key="eye.x" ref="brows" :d="BROW" />
            </g>
            <g class="extra drop">
                <path
                    d="M104 34C108 41 111 44 111 48A7 7 0 0 1 97 48C97 44 100 41 104 34Z"
                    fill="#7cc4ea"
                    stroke="#22556f"
                    stroke-width="1.800"
                />
            </g>
        </g>
        <g
            class="extra sparks"
            fill="#f5b731"
            stroke="#8a5a08"
            stroke-width="1"
        >
            <path d="M8 34l3 7 7 3-7 3-3 7-3-7-7-3 7-3z" />
            <path
                d="M112 74l2.500 6 6 2.500-6 2.500-2.500 6-2.500-6-6-2.500 6-2.500z"
            />
            <path d="M104 6l2 5 5 2-5 2-2 5-2-5-5-2 5-2z" />
        </g>
        <g class="extra snores" aria-hidden="true">
            <text x="92" y="34" font-size="17">z</text>
            <text x="103" y="18" font-size="22">Z</text>
            <text x="116" y="-2" font-size="28">Z</text>
        </g>
    </svg>
</template>

<style scoped>
/* Dark with a light edge; the other way round where the page is dark. */
.brows path {
    fill: #22323b;
    stroke: #eef4f7;
    stroke-width: 2.4;
    paint-order: stroke;
}
:global(html.dark .clippy-brows path) {
    fill: #dfe8ed;
    stroke: #22323b;
}
.snores text {
    fill: #5b7fd6;
    font:
        italic 800 20px ui-rounded,
        system-ui,
        sans-serif;
    stroke: #fff;
    stroke-width: 3;
    paint-order: stroke;
}
.extra {
    opacity: 0;
    transition: opacity 0.2s;
}
.spiral,
[data-mood='dizzy'] .pupil {
    display: none;
}
[data-mood='dizzy'] .spiral {
    display: inline;
}
:is([data-mood='worried'], [data-mood='scared']) .drop,
:is([data-mood='happy'], [data-mood='proud']) .sparks,
[data-mood='asleep'] .snores {
    opacity: 1;
}
[data-mood='asleep'] .snores text {
    animation: snore 3s ease-in-out infinite;
}
.snores text:nth-child(2) {
    animation-delay: 0.4s !important;
}
.snores text:nth-child(3) {
    animation-delay: 0.8s !important;
}
:is([data-mood='happy'], [data-mood='proud']) .sparks path {
    transform-box: fill-box;
    transform-origin: center;
    animation: spark 0.9s ease-in-out infinite alternate;
}
.sparks path:nth-child(2) {
    animation-delay: 0.3s !important;
}
@keyframes snore {
    0%,
    100% {
        opacity: 0;
        transform: translateY(5px);
    }
    50% {
        opacity: 1;
        transform: none;
    }
}
@keyframes spark {
    from {
        transform: scale(0.5) rotate(-15deg);
    }
}
@media (prefers-reduced-motion: reduce) {
    .extra * {
        animation: none !important;
    }
}
</style>
