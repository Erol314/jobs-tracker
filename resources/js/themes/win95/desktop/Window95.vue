<script setup lang="ts">
import WindowButtons95 from '@/themes/win95/desktop/WindowButtons95.vue';
import type { Rect } from '@/themes/win95/desktop/windowRect';

/** A further page on the desktop, in an iframe of its own. */
const props = defineProps<{
    id: string;
    url: string;
    title: string;
    rect: Rect;
    maximized: boolean;
    minimized: boolean;
    active: boolean;
    depth: number;
}>();
const emit = defineEmits<{
    minimize: [];
    toggle: [];
    close: [];
    nudge: [x: number, y: number, resize: boolean];
    frame: [HTMLIFrameElement | null];
}>();

// Where the window was opened. It then moves on by itself; following it here would load every page twice.
const start = props.url;
</script>

<template>
    <section
        role="region"
        :aria-label="title"
        :data-window="id"
        :data-active="active"
        :data-maximized="maximized ? '' : undefined"
        :data-floating="maximized ? undefined : ''"
        :data-minimized="minimized ? '' : undefined"
        data-test="window"
        :style="
            maximized
                ? { zIndex: depth }
                : {
                      zIndex: depth,
                      left: `${rect.x}px`,
                      top: `${rect.y}px`,
                      width: `${rect.w}px`,
                      height: `${rect.h}px`,
                  }
        "
    >
        <header data-slot="window-title">
            <h2 class="min-w-0 flex-1 truncate">{{ title }}</h2>
            <WindowButtons95
                :maximized="maximized"
                :name="title"
                @minimize="emit('minimize')"
                @toggle="emit('toggle')"
                @close="emit('close')"
                @nudge="(...by) => emit('nudge', ...by)"
            />
        </header>
        <iframe
            :ref="(el) => emit('frame', el as HTMLIFrameElement | null)"
            :src="start"
            :name="id"
            :title="title"
        />
    </section>
</template>
