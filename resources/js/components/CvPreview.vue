<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import { fixDocxSymbols } from '@/lib/docxSymbols';
import { preview as previewRoute } from '@/routes/cv';

/**
 * Shows a CV version as it was uploaded: a PDF in the browser's own viewer, a DOCX drawn by docx-preview.
 * Other files and pasted text have no original to show, so the text Claude reads is shown instead.
 */
const props = defineProps<{
    version: { id: number; text: string; preview: 'pdf' | 'docx' | null };
}>();

const mode = ref<'original' | 'text'>(
    props.version.preview ? 'original' : 'text',
);
const docx = ref<HTMLElement | null>(null);
const docxState = ref<'loading' | 'ready' | 'failed'>('loading');

// Loaded only when shown, so a page listing many versions stays light.
const renderDocx = async () => {
    if (!docx.value || docxState.value === 'ready') return;
    try {
        const [{ renderAsync }, res] = await Promise.all([
            import('docx-preview'),
            fetch(previewRoute(props.version.id).url),
        ]);
        if (!res.ok) throw new Error(res.statusText);
        await renderAsync(await res.blob(), docx.value, undefined, {
            className: 'docx',
            inWrapper: true,
            breakPages: true,
            ignoreLastRenderedPageBreak: false,
        });
        fixDocxSymbols(docx.value);
        docxState.value = 'ready';
    } catch {
        docxState.value = 'failed';
    }
};

onMounted(() => {
    if (props.version.preview === 'docx' && mode.value === 'original')
        renderDocx();
});
watch(mode, (m) => {
    if (m === 'original' && props.version.preview === 'docx') renderDocx();
});

const tab = (on: boolean) =>
    on
        ? 'rounded-md bg-primary px-3 py-1 text-sm text-primary-foreground'
        : 'rounded-md px-3 py-1 text-sm text-muted-foreground hover:bg-muted';
</script>

<template>
    <div class="grid gap-2">
        <div v-if="version.preview" class="flex gap-1">
            <button
                type="button"
                :class="tab(mode === 'original')"
                @click="mode = 'original'"
            >
                Original
            </button>
            <button
                type="button"
                :class="tab(mode === 'text')"
                @click="mode = 'text'"
            >
                Text Claude reads
            </button>
        </div>

        <iframe
            v-if="mode === 'original' && version.preview === 'pdf'"
            :src="previewRoute(version.id).url"
            title="CV preview"
            class="h-[80vh] w-full rounded-md border bg-muted"
        />
        <pre
            v-else-if="mode === 'text'"
            :class="[
                'max-h-[80vh] overflow-auto rounded-md border bg-card p-4',
                // the page's font, which a theme may set (not font-sans, which names the app's own)
                '[font-family:inherit] text-sm whitespace-pre-wrap',
            ]"
            >{{ version.text }}</pre>
        <div
            v-if="version.preview === 'docx'"
            v-show="mode === 'original'"
            class="h-[80vh] overflow-auto rounded-md border bg-muted"
        >
            <p
                v-if="docxState === 'loading'"
                class="p-4 text-sm text-muted-foreground"
            >
                Loading the document…
            </p>
            <p
                v-else-if="docxState === 'failed'"
                class="p-4 text-sm text-muted-foreground"
            >
                This document could not be drawn here. Use “Text Claude reads”
                or download the file.
            </p>
            <div ref="docx" class="cv-docx" />
        </div>
    </div>
</template>

<style scoped>
/* docx-preview draws white pages on a grey wrapper; let the wrapper follow the theme. */
.cv-docx :deep(.docx-wrapper) {
    background: transparent;
    padding: 1rem;
}
</style>
