<script setup lang="ts">
import type { ReplyRow } from '@/composables/useReplies';
import { categoryLabel, look } from '@/composables/useReplies';

defineProps<{ reply: ReplyRow }>();
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset"
        :class="look(reply).tone"
        data-test="reply-category"
    >
        <component :is="look(reply).icon" class="size-3.5" />{{
            categoryLabel(reply)
        }}
    </span>
</template>
