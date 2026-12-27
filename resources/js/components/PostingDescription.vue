<script setup lang="ts">
import { useResizeObserver } from '@vueuse/core';
import { ref, useTemplateRef } from 'vue';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

/**
 * A job description: formatted by default (the HTML comes from the server, built from Markdown with any markup in the
 * posting escaped), or the original text exactly as stored. A long one is folded until asked for.
 */
const props = defineProps<{ html: string; text: string }>();

const FOLDED_HEIGHT = 640; // px, about one screen
const FADE =
    'pointer-events-none absolute inset-x-0 bottom-0 h-24 bg-linear-to-t from-card to-transparent';
// @tailwindcss/typography, with two heading sizes and the app's colours (see the style below).
const PROSE = [
    'prose max-w-[72ch] text-[0.9375rem] prose-headings:font-semibold [&>:first-child]:mt-0',
    'prose-h2:mt-7 prose-h2:mb-2 prose-h2:text-lg prose-h3:mt-6 prose-h3:mb-1.5 prose-h3:text-base',
];
const ORIGINAL_TEXT =
    'font-mono text-xs leading-relaxed break-words whitespace-pre-wrap text-muted-foreground';
const view = ref<string | number>('formatted');
const expanded = ref(false);
const long = ref(false);
const body = useTemplateRef<HTMLElement>('body');
useResizeObserver(body, () => {
    long.value = (body.value?.scrollHeight ?? 0) > FOLDED_HEIGHT + 120;
});

const copied = ref(false);
const copy = async () => {
    await navigator.clipboard.writeText(props.text);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
};
</script>

<template>
    <section
        class="rounded-lg border bg-card p-4"
        data-test="posting-description"
    >
        <Tabs v-model="view" class="gap-0">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-medium">Job description</h2>
                <div class="flex items-center gap-2">
                    <Button
                        v-if="view === 'original'"
                        type="button"
                        size="sm"
                        variant="ghost"
                        class="h-7 px-2 text-xs"
                        @click="copy"
                        >{{ copied ? 'Copied' : 'Copy text' }}</Button
                    >
                    <TabsList
                        class="h-8"
                        data-test="posting-view"
                        aria-label="How to show the description"
                    >
                        <TabsTrigger value="formatted" class="px-2.5 text-xs"
                            >Formatted</TabsTrigger
                        >
                        <TabsTrigger value="original" class="px-2.5 text-xs"
                            >Original</TabsTrigger
                        >
                    </TabsList>
                </div>
            </div>

            <div
                class="relative mt-3 overflow-hidden"
                :style="
                    long && !expanded
                        ? { maxHeight: `${FOLDED_HEIGHT}px` }
                        : undefined
                "
            >
                <div ref="body">
                    <TabsContent value="formatted">
                        <!-- eslint-disable-next-line vue/no-v-html -- server-built, posting HTML escaped -->
                        <div
                            class="posting-text"
                            :class="PROSE"
                            data-test="posting-formatted"
                            v-html="html"
                        />
                    </TabsContent>
                    <TabsContent value="original">
                        <pre
                            data-test="posting-original"
                            :class="ORIGINAL_TEXT"
                            >{{ text }}</pre>
                    </TabsContent>
                </div>
                <div v-if="long && !expanded" :class="FADE" />
            </div>
        </Tabs>
        <Button
            v-if="long"
            type="button"
            size="sm"
            variant="outline"
            class="mt-3"
            @click="expanded = !expanded"
            >{{ expanded ? 'Show less' : 'Show all' }}</Button
        >
    </section>
</template>

<style scoped>
/* The plugin's colours, taken from the app theme, so light and dark both follow it. */
.posting-text {
    --tw-prose-body: var(--foreground);
    --tw-prose-headings: var(--foreground);
    --tw-prose-bold: var(--foreground);
    --tw-prose-links: var(--primary);
    --tw-prose-bullets: var(--muted-foreground);
    --tw-prose-counters: var(--muted-foreground);
    --tw-prose-hr: var(--border);
    --tw-prose-quotes: var(--muted-foreground);
    --tw-prose-quote-borders: var(--border);
    --tw-prose-code: var(--foreground);
}
.posting-text :deep(li > ul) {
    list-style-type: circle;
}
</style>
