<script setup lang="ts">
import { computed } from 'vue';
import type { ThemeLooks, ThemePreview } from '@/lib/themePreviews';

/** A tiny app window in a theme's colours: its light look on the left and dark on the right, cut on a slant. */
const props = defineProps<{ looks: ThemeLooks }>();

const layers = computed(() => {
    const { light, dark } = props.looks;
    const all: { look: ThemePreview; clip?: string }[] = [];
    if (light) all.push({ look: light });
    if (dark) {
        all.push({
            look: dark,
            clip: light
                ? 'polygon(62% 0, 100% 0, 100% 100%, 38% 100%)'
                : undefined,
        });
    }
    return all;
});
</script>

<template>
    <div class="relative aspect-[16/10] overflow-hidden" aria-hidden="true">
        <div
            v-for="({ look, clip }, i) in layers"
            :key="i"
            class="absolute inset-0"
            :style="{ background: look.page, clipPath: clip }"
        >
            <div
                class="absolute inset-y-0 left-0 w-[24%] border-r"
                :style="{ background: look.side, borderColor: look.line }"
            >
                <div
                    class="absolute top-[8%] right-[14%] left-[14%] h-[6%] rounded-sm"
                    :style="{ background: look.accent }"
                />
                <div
                    v-for="n in 3"
                    :key="n"
                    class="absolute right-[14%] left-[14%] h-[4%] rounded-sm opacity-35"
                    :style="{ top: `${14 + n * 8}%`, background: look.text }"
                />
            </div>
            <div
                class="absolute top-[9%] left-[30%] h-[5%] w-[28%] rounded-sm opacity-55"
                :style="{ background: look.text }"
            />
            <div
                class="absolute top-[7%] right-[6%] h-[10%] w-[16%] rounded-sm"
                :style="{ background: look.accent }"
            />
            <div
                v-for="n in 2"
                :key="n"
                class="absolute top-[26%] bottom-[10%] w-[29%] rounded border"
                :style="{
                    left: `${n === 1 ? 30 : 63}%`,
                    background: look.card,
                    borderColor: look.line,
                }"
            >
                <div
                    class="absolute top-[10%] right-[10%] left-[10%] h-[7%] rounded-sm opacity-75"
                    :style="{ background: look.text }"
                />
                <div
                    class="absolute top-[22%] left-[10%] h-[5%] w-1/2 rounded-sm opacity-35"
                    :style="{ background: look.text }"
                />
                <div
                    class="absolute top-[34%] left-[10%] h-[9%] w-[34%] rounded-full"
                    :style="{
                        background: look.accent,
                        opacity: n === 1 ? 0.9 : 0.45,
                    }"
                />
            </div>
        </div>
    </div>
</template>
