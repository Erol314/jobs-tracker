<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import DemoBanner from '@/components/DemoBanner.vue';
import TopProgress from '@/components/TopProgress.vue';
import { Toaster } from '@/components/ui/sonner';
import { useActivityPolling } from '@/composables/useActivity';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

useActivityPolling();
</script>

<template>
    <AppShell>
        <TopProgress />
        <AppSidebar />
        <AppContent class="min-w-0 overflow-x-clip">
            <DemoBanner />
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <slot />
        </AppContent>
        <Toaster />
    </AppShell>
</template>
