<script setup lang="ts">
import { avatarColour, initials } from '@/composables/useReplies';

withDefaults(defineProps<{ name: string; size?: string }>(), {
    size: 'size-10 text-sm',
});
</script>

<template>
    <span
        :class="[
            'inline-flex shrink-0 items-center justify-center rounded-xl',
            'font-semibold text-white shadow-sm select-none',
            size,
            avatarColour(name),
        ]"
        aria-hidden="true"
        >{{ initials(name) }}</span
    >
</template>
