<script setup lang="ts">
import { Head, router, usePoll } from '@inertiajs/vue3';
import { LayoutDashboard, LayoutGrid, List } from '@lucide/vue';
import { useLocalStorage } from '@vueuse/core';
import { computed, watch } from 'vue';
import { toast } from 'vue-sonner';
import Heading from '@/components/Heading.vue';
import SourcesCards from '@/components/sources/SourcesCards.vue';
import SourcesList from '@/components/sources/SourcesList.vue';
import SourcesOverview from '@/components/sources/SourcesOverview.vue';
import type { SourcesProps } from '@/composables/useSources';
import { active } from '@/composables/useSources';
import { board as boardPage } from '@/routes';
import { index } from '@/routes/sources';

const props = defineProps<SourcesProps>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Sources', href: index() }] },
});

const description =
    'Where jobs come from. Enabled boards are checked every 6 hours while the app runs (composer dev).';

// The owner picks how boards are shown; remembered in this browser. Cards is the default.
const layouts = [
    { key: 'cards', label: 'Cards', icon: LayoutGrid, component: SourcesCards },
    { key: 'list', label: 'List', icon: List, component: SourcesList },
    {
        key: 'overview',
        label: 'Overview',
        icon: LayoutDashboard,
        component: SourcesOverview,
    },
] as const;
type LayoutKey = (typeof layouts)[number]['key'];
// Read once mounted: there is no localStorage while the page renders on the server.
const stored = useLocalStorage<string>('sources-layout', 'cards', {
    initOnMounted: true,
});
const layout = computed<LayoutKey>({
    get: () => layouts.find((l) => l.key === stored.value)?.key ?? 'cards',
    set: (key) => (stored.value = key),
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
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading title="Sources" :description="description" />
            <div
                class="flex items-center gap-1 rounded-lg border bg-card p-1 text-sm shadow-sm"
                role="radiogroup"
                aria-label="Layout"
                data-test="layout-picker"
            >
                <button
                    v-for="l in layouts"
                    :key="l.key"
                    type="button"
                    role="radio"
                    :aria-checked="layout === l.key"
                    :title="`Show boards as ${l.label.toLowerCase()}`"
                    class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 font-medium transition-colors"
                    :class="
                        layout === l.key
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                    "
                    @click="layout = l.key"
                >
                    <component :is="l.icon" class="size-4" />{{ l.label }}
                </button>
            </div>
        </div>

        <component
            :is="layouts.find((l) => l.key === layout)!.component"
            v-bind="props"
        />
    </div>
</template>
