<script setup lang="ts">
import type { PageChange } from '@/lib/pageApp';

/** The code of a change, for reading. Scripts are often one endless line, which must stay inside the box. */
defineProps<{ change: Pick<PageChange, 'css' | 'js'> }>();
</script>

<template>
    <pre
        class="max-h-64 min-w-0 overflow-auto rounded-md bg-muted p-2 text-xs wrap-anywhere whitespace-pre-wrap"
        tabindex="0"
        data-test="change-code"
        >{{ [change.css, change.js].filter(Boolean).join('\n\n') }}</pre>
</template>
