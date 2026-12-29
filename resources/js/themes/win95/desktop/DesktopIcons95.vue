<script setup lang="ts">
import {
    FileText,
    LayoutGrid,
    Mail,
    Radar,
    Settings,
    UserRound,
} from '@lucide/vue';
import { ref, useTemplateRef } from 'vue';
import { boundsOf } from '@/themes/win95/desktop/useWindowDrag';
import type { Rect } from '@/themes/win95/desktop/windowRect';
import { rectBetween, touching } from '@/themes/win95/desktop/windowRect';
import { board } from '@/routes';
import { index as cvIndex } from '@/routes/cv';
import { edit as editJobProfile } from '@/routes/job-profile';
import { edit as editSettings } from '@/routes/profile';
import { index as repliesIndex } from '@/routes/replies';
import { index as sourcesIndex } from '@/routes/sources';

/** The desktop behind the windows: icons to open pages with, and a dotted box to select them with. */
defineProps<{ covered: boolean }>();
const emit = defineEmits<{ open: [string] }>();

const icons = [
    { title: 'Board', href: board().url, icon: LayoutGrid, fill: '#8fd3ff' },
    {
        title: 'Replies',
        href: repliesIndex().url,
        icon: Mail,
        fill: '#ffffff90',
    },
    {
        title: 'Sources',
        href: sourcesIndex().url,
        icon: Radar,
        fill: '#b7f0a8',
    },
    {
        title: 'Job profile',
        href: editJobProfile().url,
        icon: UserRound,
        fill: '#ffd9a8',
    },
    { title: 'CV', href: cvIndex().url, icon: FileText, fill: '#fff' },
    {
        title: 'Settings',
        href: editSettings().url,
        icon: Settings,
        fill: '#d0d0d0',
    },
];

/** A press that moves less than this is a click, not a box. */
const SLACK = 3;
const at = (event: PointerEvent) => ({
    x: Math.round(event.clientX),
    y: Math.round(event.clientY),
});

const buttons = useTemplateRef<HTMLButtonElement[]>('buttons');
const selected = ref<string[]>([]);
const band = ref<Rect | null>(null);
let from: { x: number; y: number } | null = null;
/** Already selected when the box was started with Ctrl. */
let kept: string[] = [];

const start = (event: PointerEvent) => {
    if (event.button !== 0 || event.target !== event.currentTarget) return;
    from = at(event);
    kept = event.ctrlKey || event.shiftKey ? [...selected.value] : [];
    selected.value = kept;
    (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
};
const stretch = (event: PointerEvent) => {
    if (!from) return;
    const box = rectBetween(from, at(event));
    if (!band.value && box.w < SLACK && box.h < SLACK) return;
    band.value = box;
    const inside = icons
        .filter((_, i) => {
            const button = buttons.value?.[i];

            return button && touching(box, boundsOf(button));
        })
        .map((icon) => icon.title);
    selected.value = [...new Set([...kept, ...inside])];
};
const end = () => {
    from = null;
    band.value = null;
};

const select = (title: string, event: MouseEvent) => {
    if (!event.ctrlKey) selected.value = [title];
    else if (selected.value.includes(title)) {
        selected.value = selected.value.filter((t) => t !== title);
    } else selected.value = [...selected.value, title];
};
/** Opens this icon, and with it all others that are selected. */
const openAll = (title: string) =>
    icons
        .filter(
            (icon) =>
                icon.title === title ||
                (selected.value.includes(title) &&
                    selected.value.includes(icon.title)),
        )
        .forEach((icon) => emit('open', icon.href));
</script>

<template>
    <div
        data-slot="desktop"
        data-test="desktop"
        :inert="covered"
        @pointerdown="start"
        @pointermove="stretch"
        @pointerup="end"
        @pointercancel="end"
    >
        <button
            v-for="icon in icons"
            :key="icon.title"
            ref="buttons"
            type="button"
            data-slot="desktop-icon"
            data-test="desktop-icon"
            :aria-pressed="selected.includes(icon.title)"
            :aria-label="`${icon.title}, press Enter to open`"
            @click="select(icon.title, $event)"
            @dblclick="openAll(icon.title)"
            @keydown.enter.prevent="openAll(icon.title)"
        >
            <component
                :is="icon.icon"
                class="size-8"
                stroke="#000"
                stroke-width="1.4"
                :fill="icon.fill"
            />
            <span>{{ icon.title }}</span>
        </button>
        <div
            v-if="band"
            data-slot="desktop-band"
            :style="{
                left: `${band.x}px`,
                top: `${band.y}px`,
                width: `${band.w}px`,
                height: `${band.h}px`,
            }"
        />
    </div>
</template>
