<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, defineAsyncComponent } from 'vue';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import HintLayer from '@/components/HintLayer.vue';
import TopProgress from '@/components/TopProgress.vue';
import { Toaster } from '@/components/ui/sonner';
import { useActivityPolling } from '@/composables/useActivity';
import { usePageChanges } from '@/composables/usePageChanges';
import { useSecretWord } from '@/composables/useSecretWord';
import type { BreadcrumbItem } from '@/types';

// Loaded only when shown, so they cost the other pages nothing.
const Clippy = defineAsyncComponent(
    () => import('@/components/clippy/Clippy.vue'),
);
const DefuseRound = defineAsyncComponent(
    () => import('@/components/easter/DefuseRound.vue'),
);

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

useActivityPolling();
usePageChanges();
const page = usePage();
const clippy = computed(() => page.props.clippy);
const { found: defusing } = useSecretWord('valorant');
</script>

<template>
    <AppShell variant="sidebar">
        <TopProgress />
        <AppSidebar />
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip">
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <slot />
            <!-- Room to scroll the end of a page clear of the paperclip. -->
            <div
                v-if="clippy"
                class="h-28 shrink-0"
                data-slot="clippy-space"
                aria-hidden="true"
            />
        </AppContent>
        <Clippy v-if="clippy" :alarmed="defusing" />
        <DefuseRound v-if="defusing" @close="defusing = false" />
        <HintLayer />
        <Toaster position="bottom-center" />
    </AppShell>
</template>
