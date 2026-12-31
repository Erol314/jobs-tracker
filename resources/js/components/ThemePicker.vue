<script setup lang="ts">
import { Check } from '@lucide/vue';
import { RadioGroupItem, RadioGroupRoot } from 'reka-ui';
import previews from 'virtual:theme-previews';
import ThemeThumbnail from '@/components/ThemeThumbnail.vue';
import { useTheme } from '@/composables/useTheme';
import type { Theme } from '@/themes/registry';
import { themes } from '@/themes/registry';

/** Where each theme's stylesheet is, from the server; the default theme has none. */
const props = defineProps<{ stylesheets: Record<string, string> }>();

const { theme, pickTheme } = useTheme();

const looksLabel = ({ modes }: Theme): string => {
    if (modes.length > 1) return 'Light · Dark';
    return modes[0] === 'dark' ? 'Dark only' : 'Light only';
};

const pick = (id: unknown) => {
    if (typeof id === 'string') pickTheme(id, props.stylesheets[id] ?? null);
};
</script>

<template>
    <!-- A radio group: Tab reaches the picked card, the arrow keys move between them. -->
    <RadioGroupRoot
        :model-value="theme"
        aria-label="Theme"
        class="grid max-w-2xl grid-cols-2 gap-3 sm:grid-cols-3"
        @update:model-value="pick"
    >
        <RadioGroupItem
            v-for="t in themes"
            :key="t.id"
            :value="t.id"
            :data-test="`look-${t.id}`"
            :class="[
                'overflow-hidden rounded-lg border bg-card text-left transition-colors hover:border-foreground/40',
                'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
                'data-[state=checked]:border-primary data-[state=checked]:ring-2 data-[state=checked]:ring-primary',
            ]"
        >
            <ThemeThumbnail :looks="previews[t.id] ?? {}" class="border-b" />
            <span class="flex items-start gap-2 px-2.5 pt-2 pb-2.5">
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-medium">{{ t.label }}</span>
                    <span class="block text-xs text-muted-foreground">
                        {{ looksLabel(t) }}
                    </span>
                </span>
                <span
                    v-if="theme === t.id"
                    :class="[
                        'mt-0.5 grid size-5 shrink-0 place-items-center rounded-full',
                        'bg-primary text-primary-foreground',
                    ]"
                >
                    <Check class="size-3.5" />
                </span>
            </span>
        </RadioGroupItem>
    </RadioGroupRoot>
</template>
