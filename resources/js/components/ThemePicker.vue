<script setup lang="ts">
import { useTheme } from '@/composables/useTheme';
import { themes } from '@/themes/registry';

/** Where each theme's stylesheet is, from the server; the default theme has none. */
const props = defineProps<{ stylesheets: Record<string, string> }>();

const { theme, pickTheme } = useTheme();
</script>

<template>
    <div
        class="inline-flex flex-wrap gap-1 rounded-lg border bg-card p-1"
        role="radiogroup"
        aria-label="Theme"
    >
        <button
            v-for="{ id, label } in themes"
            :key="id"
            type="button"
            role="radio"
            :aria-checked="theme === id"
            :data-test="`look-${id}`"
            :class="[
                'rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
                theme === id
                    ? 'bg-primary text-primary-foreground'
                    : 'text-muted-foreground hover:bg-muted hover:text-foreground',
            ]"
            @click="pickTheme(id, props.stylesheets[id] ?? null)"
        >
            {{ label }}
        </button>
    </div>
</template>
