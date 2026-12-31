<script setup lang="ts">
import { NO_WALLPAPER, useWallpaper } from '@/composables/useWallpaper';
import type { Wallpaper } from '@/composables/useWallpaper';

/** The presets with their files, and the current choice, from the server. */
const props = defineProps<{ wallpapers: Wallpaper[]; current: string }>();

const { wallpaper, pickWallpaper } = useWallpaper(props.current);

const option = (checked: boolean) => [
    'grid w-32 gap-1.5 rounded-lg border p-1.5 text-left text-xs font-medium transition-colors',
    checked
        ? 'border-primary bg-card ring-2 ring-primary'
        : 'bg-card text-muted-foreground hover:text-foreground',
];
const THUMB = 'block h-16 rounded-md bg-cover bg-center';
</script>

<template>
    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Background">
        <button
            type="button"
            role="radio"
            :aria-checked="wallpaper === NO_WALLPAPER"
            data-test="wallpaper-none"
            :class="option(wallpaper === NO_WALLPAPER)"
            @click="pickWallpaper(NO_WALLPAPER, null)"
        >
            <!-- The theme's own background, as the theme draws it. -->
            <span
                :class="THUMB"
                :style="{ background: 'var(--theme-wallpaper)' }"
            />
            Theme's own
        </button>
        <button
            v-for="w in wallpapers"
            :key="w.id"
            type="button"
            role="radio"
            :aria-checked="wallpaper === w.id"
            :data-test="`wallpaper-${w.id}`"
            :class="option(wallpaper === w.id)"
            @click="pickWallpaper(w.id, { light: w.light, dark: w.dark })"
        >
            <span
                :class="[THUMB, 'dark:hidden']"
                :style="{ backgroundImage: `url('${w.light}')` }"
            />
            <span
                :class="[THUMB, 'hidden dark:block']"
                :style="{ backgroundImage: `url('${w.dark}')` }"
            />
            {{ w.label }}
        </button>
    </div>
</template>
