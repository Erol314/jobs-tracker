<script setup lang="ts">
import type { Board } from '@/composables/useSources';

defineProps<{ board: Board }>();
</script>

<template>
    <div v-if="board.progress" class="grid gap-1.5">
        <p class="text-sm">
            {{ board.progress.step
            }}<span v-if="board.worker_missing" class="text-amber-600">
                — still waiting: is
                <code class="font-mono">composer dev</code> running?</span
            >
        </p>
        <div class="h-2 w-full overflow-hidden rounded-full bg-muted">
            <div
                class="h-full rounded-full bg-gradient-to-r from-primary/70 to-primary transition-[width] duration-700"
                :class="{ 'w-1/4 animate-pulse': board.status === 'queued' }"
                :style="
                    board.status === 'running'
                        ? { width: `${Math.max(4, board.progress.percent)}%` }
                        : undefined
                "
            />
        </div>
    </div>
</template>
