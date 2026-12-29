<script setup lang="ts">
import AiMeter from '@/components/AiMeter.vue';
import { Link, usePage } from '@inertiajs/vue3';
import {
    FileText,
    Gauge,
    FolderGit2,
    LayoutGrid,
    Mail,
    Pin,
    PinOff,
    Plus,
    Radar,
    UserRound,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Button } from '@/components/ui/button';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { board, dashboard, usage } from '@/routes';
import { index as cvIndex } from '@/routes/cv';
import { create as createJob } from '@/routes/jobs';
import { index as repliesIndex } from '@/routes/replies';
import { index as sourcesIndex } from '@/routes/sources';
import { edit as editJobProfile } from '@/routes/job-profile';
import type { NavItem } from '@/types';

const page = usePage();
const { open: pinned, isMobile, setOpen } = useSidebar();

const mainNavItems = computed<NavItem[]>(() => [
    {
        title: 'Board',
        href: board(),
        icon: LayoutGrid,
    },
    {
        title: 'Replies',
        href: repliesIndex(),
        icon: Mail,
        badge: page.props.repliesNeedingYou,
    },
    {
        title: 'Add job',
        href: createJob(),
        icon: Plus,
    },
    {
        title: 'Sources',
        href: sourcesIndex(),
        icon: Radar,
    },
    {
        title: 'Job profile',
        href: editJobProfile(),
        icon: UserRound,
    },
    {
        title: 'CV',
        href: cvIndex(),
        icon: FileText,
    },
    {
        title: 'Usage',
        href: usage(),
        icon: Gauge,
    },
]);

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/Erol314/jobs-tracker',
        icon: FolderGit2,
    },
];
</script>

<template>
    <Sidebar collapsible="offcanvas" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem class="flex items-center gap-1">
                    <SidebarMenuButton size="lg" as-child class="min-w-0">
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                    <Button
                        v-if="!isMobile"
                        variant="ghost"
                        size="icon-sm"
                        class="shrink-0 text-sidebar-foreground/80 hover:bg-sidebar-accent"
                        :aria-pressed="pinned"
                        :title="
                            pinned
                                ? 'Unpin: hide the panel until you point at the left edge'
                                : 'Pin: keep the panel open'
                        "
                        :aria-label="
                            pinned
                                ? 'Unpin the side panel'
                                : 'Pin the side panel'
                        "
                        data-test="pin-panel"
                        @click="setOpen(!pinned)"
                    >
                        <PinOff v-if="pinned" />
                        <Pin v-else />
                    </Button>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <AiMeter />
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
