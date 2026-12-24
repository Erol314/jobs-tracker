<script setup lang="ts">
import { ref } from 'vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{ value: string }>();

const copied = ref(false);
const copy = async () => {
    await navigator.clipboard.writeText(props.value);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
};
</script>

<template>
    <span class="inline-flex max-w-full items-center gap-1 align-middle">
        <code
            class="rounded bg-background px-2 py-0.5 font-mono text-xs break-all"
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
