<script setup lang="ts">
import type { Board } from '@/composables/useSources';
import { toggle } from '@/composables/useSources';

defineProps<{ board: Board; showLabel?: boolean }>();
</script>

<template>
    <button
        type="button"
        role="switch"
        :aria-checked="board.enabled"
        :aria-label="`${board.name}: ${board.enabled ? 'on' : 'off'}`"
        :class="[
            'group inline-flex items-center gap-2 rounded-full text-sm font-medium',
            'focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
        ]"
        @click="toggle(board)"
    >
        <span
            class="relative inline-flex h-6 w-11 items-center rounded-full border transition-colors"
            :class="
                board.enabled
                    ? 'border-primary bg-primary'
                    : 'border-border bg-muted'
            "
        >
            <span
                class="inline-block size-5 rounded-full shadow transition-transform"
                :class="
                    board.enabled
                        ? 'translate-x-5 bg-primary-foreground'
                        : 'translate-x-0.5 bg-foreground/70'
                "
            />
        </span>
        <span
            v-if="showLabel"
            :class="board.enabled ? 'text-foreground' : 'text-muted-foreground'"
            >{{ board.enabled ? 'On' : 'Off' }}</span
        >
    </button>
</template>
