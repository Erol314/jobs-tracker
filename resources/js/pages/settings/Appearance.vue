<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import ThemePicker from '@/components/ThemePicker.vue';
import WallpaperPicker from '@/components/WallpaperPicker.vue';
import { useTheme } from '@/composables/useTheme';
import type { Wallpaper, WallpaperFiles } from '@/composables/useWallpaper';
import { edit } from '@/routes/appearance';
import { onlyMode, themeById, themes } from '@/themes/registry';

defineProps<{
    stylesheets: Record<string, string>;
    wallpapers: Wallpaper[];
    wallpaper: string;
    upload: WallpaperFiles | null;
    maxFileBytes: number;
    serverMaxBytes: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Appearance settings',
                href: edit(),
            },
        ],
    },
});

const { theme } = useTheme();
const only = computed(() => onlyMode(theme.value));
const active = computed(() => themeById(theme.value));
</script>

<template>
    <Head title="Appearance settings" />

    <h1 class="sr-only">Appearance settings</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Appearance settings"
            description="Update the appearance settings for your account"
        />
        <!-- First: it decides which look each theme shows, and which half of each card applies. -->
        <section class="space-y-3">
            <h2 class="text-sm font-medium">Light or dark</h2>
            <AppearanceTabs />
            <p v-if="only" class="text-sm text-muted-foreground">
                {{ active.label }} has a {{ only }} look only.
            </p>
        </section>
        <section v-if="themes.length > 1" class="space-y-3">
            <h2 class="text-sm font-medium">Theme</h2>
            <ThemePicker :stylesheets="stylesheets" />
            <p v-if="active.note" class="text-sm text-muted-foreground">
                {{ active.note }}
            </p>
        </section>
        <section v-if="active.wallpaper" class="space-y-3">
            <h2 class="text-sm font-medium">Background</h2>
            <WallpaperPicker
                :wallpapers="wallpapers"
                :current="wallpaper"
                :upload="upload"
                :max-file-bytes="maxFileBytes"
                :server-max-bytes="serverMaxBytes"
            />
        </section>
    </div>
</template>
