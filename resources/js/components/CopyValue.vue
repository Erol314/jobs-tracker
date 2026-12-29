<script setup lang="ts">
import { useClipboard } from '@vueuse/core';
import { Button } from '@/components/ui/button';

const props = defineProps<{ value: string }>();

const { copy: copyText, copied } = useClipboard({ copiedDuring: 2000 });
const copy = () => copyText(props.value);
</script>

<template>
    <span class="inline-flex max-w-full items-center gap-1 align-middle">
        <code
            class="rounded border bg-muted px-2 py-0.5 font-mono text-xs break-all"
            >{{ value }}</code
        >
        <Button
            type="button"
            size="sm"
            variant="ghost"
            class="h-6 px-2 text-xs"
            @click="copy"
            >{{ copied ? 'Copied' : 'Copy' }}</Button
        >
    </span>
</template>
