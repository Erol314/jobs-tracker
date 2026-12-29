<script setup lang="ts">
import { FileText } from '@lucide/vue';

// What Claude read from the CV for one field, shown under it when it differs from the field.
defineProps<{ value?: string }>();
defineEmits<{ use: [] }>();
</script>

<template>
    <p
        v-if="value"
        class="flex flex-wrap items-center gap-1 text-xs text-muted-foreground"
        data-test="cv-hint"
    >
        <FileText class="size-3.5" />
        From your CV:
        <span class="text-foreground">{{ value }}</span>
        <button
            type="button"
            class="underline hover:text-foreground"
            @click="$emit('use')"
        >
            Use
        </button>
    </p>
</template>
