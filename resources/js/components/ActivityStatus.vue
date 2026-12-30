<script setup lang="ts">
import { TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import { Spinner } from '@/components/ui/spinner';
import { STALLED, useActivity } from '@/composables/useActivity';

/** Says in words what the bar at the top of the page is about. */
const { activity } = useActivity();
const tasks = computed(() => activity.value?.tasks ?? []);
const stalled = computed(() => activity.value?.stalled ?? false);
const text = (t: { label: string; percent: number | null }) =>
    t.percent === null ? t.label : `${t.label} (${t.percent}%)`;
const first = computed(() => tasks.value[0]);
const title = computed(() =>
    [...(stalled.value ? [STALLED] : []), ...tasks.value.map(text)].join('\n'),
);
</script>

<template>
    <p
        v-if="first"
        class="flex min-w-0 items-center gap-2 text-sm text-muted-foreground"
        :title="title"
        data-test="activity-status"
    >
        <template v-if="stalled">
            <TriangleAlert class="size-4 shrink-0" />
            <span class="truncate">{{ STALLED }}</span>
        </template>
        <template v-else>
            <Spinner class="size-4 shrink-0 text-primary" />
            <span class="truncate">{{ text(first) }}</span>
            <span v-if="tasks.length > 1" class="shrink-0"
                >+{{ tasks.length - 1 }}</span
            >
        </template>
    </p>
</template>
