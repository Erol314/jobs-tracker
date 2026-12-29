<script setup lang="ts">
defineProps<{ maximized: boolean; name: string }>();
const emit = defineEmits<{
    minimize: [];
    toggle: [];
    close: [];
    nudge: [x: number, y: number, resize: boolean];
}>();
const STEP = 20;
const ARROWS: Record<string, [number, number]> = {
    ArrowLeft: [-STEP, 0],
    ArrowRight: [STEP, 0],
    ArrowUp: [0, -STEP],
    ArrowDown: [0, STEP],
};
const onKey = (event: KeyboardEvent) => {
    const by = ARROWS[event.key];
    if (!by || event.ctrlKey || event.altKey || event.metaKey) return;
    event.preventDefault();
    emit('nudge', ...by, event.shiftKey);
};
/** The cross, dot by dot. */
const CROSS =
    'M0 1h2v1h1v1h1v1h1V3h1V2h1V1h2v1H8v1H7v1H6v1h1v1h1v1h1v1H7V7' +
    'H6V6H5V5H4v1H3v1H2v1H0V7h1V6h1V5h1V4H2V3H1V2H0z';
</script>

<template>
    <div
        data-slot="window-buttons"
        role="group"
        :aria-label="`Window ${name}`"
        aria-description="The arrow keys move the window, with Shift they resize it."
        @keydown="onKey"
    >
        <button
            type="button"
            title="Minimize"
            :aria-label="`Minimize ${name}`"
            data-test="minimize"
            @click="emit('minimize')"
        >
            <svg viewBox="0 0 9 9"><path d="M1 7h6v2H1z" /></svg>
        </button>
        <button
            type="button"
            :title="maximized ? 'Restore' : 'Maximize'"
            :aria-label="`${maximized ? 'Restore' : 'Maximize'} ${name}`"
            data-test="maximize"
            @click="emit('toggle')"
        >
            <svg viewBox="0 0 9 9">
                <path
                    v-if="maximized"
                    fill-rule="evenodd"
                    d="M2 0h7v6H7v3H0V3h2zM3 2v1h4v2h1V2zM1 5v3h5V5z"
                />
                <path v-else fill-rule="evenodd" d="M0 0h9v9H0zM1 2v6h7V2z" />
            </svg>
        </button>
        <button
            type="button"
            title="Close"
            :aria-label="`Close ${name}`"
            data-test="close"
            @click="emit('close')"
        >
            <svg viewBox="0 0 9 9">
                <path :d="CROSS" />
            </svg>
        </button>
    </div>
</template>
