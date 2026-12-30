<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import ProgressBar from '@/components/ProgressBar.vue';
import { STALLED, useActivity } from '@/composables/useActivity';

/** The thin bar across the top of every page while the app works in the background. */
const { activity } = useActivity();
const tasks = computed(() => activity.value?.tasks ?? []);
const stalled = computed(() => activity.value?.stalled ?? false);
const main = computed(
    () => tasks.value.find((t) => t.percent !== null) ?? tasks.value[0],
);

// Read out by a screen reader: what starts and that it is done, not every step.
const news = ref('');
watch([stalled, () => main.value?.key], () => {
    if (stalled.value) news.value = STALLED;
    else if (main.value) news.value = main.value.label;
    else news.value = 'Background work is done.';
});
</script>

<template>
    <ProgressBar
        v-if="main && !stalled"
        :percent="main.percent"
        :label="main.label"
        class="fixed! inset-x-0 top-0 z-50 h-1 rounded-none"
        data-test="top-progress"
    />
    <p class="sr-only" role="status" data-slot="activity-news">{{ news }}</p>
</template>
