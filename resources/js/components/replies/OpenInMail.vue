<script setup lang="ts">
import { ExternalLink, Mail } from '@lucide/vue';
import type { ReplyRow } from '@/composables/useReplies';

// A real button, not grey text: opening the email itself is often the next step.
withDefaults(defineProps<{ reply: ReplyRow; compact?: boolean }>(), {
    compact: false,
});
</script>

<template>
    <a
        v-if="reply.web_url"
        :href="reply.web_url"
        target="_blank"
        rel="noopener"
        :title="`Open this email in ${reply.provider_label}`"
        :class="[
            'inline-flex shrink-0 items-center gap-1.5 rounded-md border bg-background font-medium shadow-xs',
            'transition-colors hover:border-red-300 hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-500/10',
            compact ? 'size-8 justify-center' : 'h-8 px-3 text-sm',
        ]"
        data-test="open-in-mail"
    >
        <Mail class="size-4 text-red-600" />
        <template v-if="!compact"
            >Open in {{ reply.provider_label }}
            <ExternalLink class="size-3.5 text-muted-foreground"
        /></template>
    </a>
</template>
