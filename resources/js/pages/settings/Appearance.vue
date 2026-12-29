<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import ThemePicker from '@/components/ThemePicker.vue';
import { useTheme } from '@/composables/useTheme';
import { edit } from '@/routes/appearance';
import { hasDark, themeById, themes } from '@/themes/registry';

defineProps<{ stylesheets: Record<string, string> }>();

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
const lightOnly = computed(() => !hasDark(theme.value));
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
        <section v-if="themes.length > 1" class="space-y-3">
            <h2 class="text-sm font-medium">Theme</h2>
            <ThemePicker :stylesheets="stylesheets" />
        </section>
        <section class="space-y-3">
            <h2 class="text-sm font-medium">Light or dark</h2>
            <AppearanceTabs />
            <p v-if="lightOnly" class="text-sm text-muted-foreground">
                {{ themeById(theme).label }} has a light look only.
            </p>
        </section>
    </div>
</template>
