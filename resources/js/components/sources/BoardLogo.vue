<script setup lang="ts">
import { Hand } from '@lucide/vue';
import { logo } from '@/composables/useSources';

withDefaults(defineProps<{ boardKey: string; name: string; size?: string }>(), {
    size: 'size-10',
});
</script>

<template>
    <span
        class="inline-flex shrink-0 items-center justify-center overflow-hidden rounded-xl border shadow-sm"
        :class="[size, logo(boardKey) ? 'bg-white' : 'bg-card']"
    >
        <img
            v-if="logo(boardKey)"
            :src="logo(boardKey)!"
            :alt="`${name} logo`"
            class="size-full object-cover"
        />
        <Hand v-else class="size-1/2 text-primary" aria-hidden="true" />
    </span>
</template>
