<script setup lang="ts">
import AiMeter from '@/components/AiMeter.vue';
import { Link, usePage } from '@inertiajs/vue3';
import {
    FileText,
    Gauge,
    FolderGit2,
    LayoutGrid,
    Mail,
    Radar,
    Plus,
    UserRound,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { board, dashboard, usage } from '@/routes';
import { index as cvIndex } from '@/routes/cv';
import { create as createJob } from '@/routes/jobs';
import { index as repliesIndex } from '@/routes/replies';
import { index as sourcesIndex } from '@/routes/sources';
import { edit as editJobProfile } from '@/routes/job-profile';
import type { NavItem } from '@/types';

const page = usePage();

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
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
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
