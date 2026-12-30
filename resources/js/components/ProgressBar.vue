<script setup lang="ts">
/** A real percentage when there is one; otherwise a bar that moves, to say "working" without inventing a number. */
defineProps<{ percent: number | null; label: string }>();
</script>

<template>
    <div
        role="progressbar"
        :aria-label="label"
        :aria-valuenow="percent ?? undefined"
        aria-valuemin="0"
        aria-valuemax="100"
        data-slot="progress"
        class="relative h-2 w-full overflow-hidden rounded-full bg-muted"
    >
        <div
            v-if="percent !== null"
            data-slot="progress-fill"
            class="h-full rounded-full bg-primary transition-[width] duration-700"
            :style="{ width: `${Math.min(100, Math.max(4, percent))}%` }"
        />
        <div
            v-else
            data-slot="progress-fill"
            class="progress-sweep absolute inset-y-0 rounded-full bg-primary"
        />
    </div>
</template>
