<script setup lang="ts">
import { Head, router, usePoll } from '@inertiajs/vue3';
import { watch } from 'vue';
import { toast } from 'vue-sonner';
import Heading from '@/components/Heading.vue';
import SourcesList from '@/components/sources/SourcesList.vue';
import type { SourcesProps } from '@/composables/useSources';
import { active } from '@/composables/useSources';
import { board as boardPage } from '@/routes';
import { index } from '@/routes/sources';

const props = defineProps<SourcesProps>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Sources', href: index() }] },
});

// Reload only the boards every 1.5 s while one is fetching; stop when all are idle.
const poll = usePoll(
    1500,
    { only: ['boards'] },
    { autoStart: false, keepAlive: false },
);
watch(
    () => props.boards.some(active),
    (fetching) => (fetching ? poll.start() : poll.stop()),
    { immediate: true },
);

// A board that just finished gets a toast with its result.
watch(
    () => props.boards,
    (now, before) => {
        for (const b of now) {
            const was = before?.find((x) => x.key === b.key);
            if (!was || !active(was) || active(b)) continue;
            if (b.last_error) {
                toast.error(`${b.name}: ${b.last_error}`);
            } else if (b.last_added) {
                toast.success(`${b.name}: ${b.last_added} new jobs`, {
                    action: {
                        label: 'View',
                        onClick: () => router.visit(boardPage()),
                    },
                });
            } else {
                toast(`${b.name}: no new jobs this time`);
            }
        }
    },
);
</script>

<template>
    <Head title="Sources" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4">
        <Heading
            title="Sources"
            description="Where jobs come from. Enabled boards are checked every 6 hours while the app runs (composer dev)."
        />

        <SourcesList v-bind="props" />
    </div>
</template>
