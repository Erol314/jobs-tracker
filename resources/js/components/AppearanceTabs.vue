<script setup lang="ts">
import { Monitor, Moon, Sun } from '@lucide/vue';
import { computed } from 'vue';
import { useAppearance } from '@/composables/useAppearance';
import { useTheme } from '@/composables/useTheme';
import { onlyMode } from '@/themes/registry';

const { appearance, updateAppearance } = useAppearance();
const { theme } = useTheme();
/** A theme with one look always wears it: that tab shows as picked, the others are off. */
const only = computed(() => onlyMode(theme.value));
const picked = (value: string) => (only.value ?? appearance.value) === value;

const tabs = [
    { value: 'light', Icon: Sun, label: 'Light' },
    { value: 'dark', Icon: Moon, label: 'Dark' },
    { value: 'system', Icon: Monitor, label: 'System' },
] as const;
</script>

<template>
    <div
        class="inline-flex flex-wrap gap-1 rounded-lg border bg-card p-1"
        role="radiogroup"
        aria-label="Light or dark"
    >
        <button
            v-for="{ value, Icon, label } in tabs"
            :key="value"
            type="button"
            role="radio"
            :aria-checked="picked(value)"
            :disabled="only !== null && value !== only"
            :data-test="`theme-${value}`"
            :class="[
                'inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
                picked(value)
                    ? 'bg-primary text-primary-foreground'
                    : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                'disabled:opacity-50',
            ]"
            @click="updateAppearance(value)"
        >
            <component :is="Icon" class="size-4" />{{ label }}
        </button>
    </div>
</template>
