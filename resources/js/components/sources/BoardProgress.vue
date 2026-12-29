<script setup lang="ts">
import { computed } from 'vue';
import ProgressBar from '@/components/ProgressBar.vue';
import { useActivity } from '@/composables/useActivity';
import type { Board } from '@/composables/useSources';

const props = defineProps<{ board: Board }>();

// The activity check knows better than the page's own data, which reloads only when a fetch starts or ends.
const { task } = useActivity();
const live = computed(() => task(`board:${props.board.key}`));
const step = computed(() =>
    live.value
        ? live.value.label.slice(props.board.name.length + 2)
        : props.board.progress?.step,
);
const percent = computed(() =>
    live.value
        ? live.value.percent
        : props.board.status === 'running'
          ? (props.board.progress?.percent ?? 0)
          : null,
);
</script>

<template>
    <div v-if="board.progress" class="grid gap-1.5">
        <p class="text-sm">
            {{ step
            }}<span v-if="board.worker_missing" class="text-warning">
                — still waiting: is
                <code class="font-mono">composer dev</code> running?</span
            >
        </p>
        <ProgressBar :percent="percent" :label="`${board.name}: ${step}`" />
    </div>
</template>
