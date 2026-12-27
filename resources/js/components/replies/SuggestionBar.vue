<script setup lang="ts">
import { ArrowRight, Check, X } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import type { ReplyRow } from '@/composables/useReplies';
import {
    acceptReply,
    dismissReply,
    reasonLabel,
    stageLabel,
    stepLabel,
} from '@/composables/useReplies';

// The stage change a reply suggests, shown as "Applied → In process", with the two answers as real buttons.
defineProps<{ reply: ReplyRow }>();
</script>

<template>
    <div
        v-if="reply.suggested_stage"
        class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border border-primary/25 bg-primary/5 px-3 py-2"
        data-test="reply-suggestion"
    >
        <span
            v-if="
                reply.suggested_step &&
                reply.job?.stage === reply.suggested_stage
            "
            class="text-sm font-medium"
            >Mark the job as
            <span
                class="rounded-md bg-primary px-2 py-0.5 font-semibold text-primary-foreground"
                >{{ stepLabel(reply.suggested_step) }}</span
            >?</span
        >
        <span v-else class="text-sm font-medium">Move the job?</span>
        <span
            v-if="reply.job?.stage !== reply.suggested_stage"
            class="inline-flex items-center gap-1.5 text-sm"
        >
            <span
                v-if="reply.job"
                class="rounded-md border bg-background px-2 py-0.5 text-muted-foreground"
                >{{ stageLabel(reply.job.stage) }}</span
            >
            <ArrowRight class="size-4 text-primary" />
            <span
                class="rounded-md bg-primary px-2 py-0.5 font-semibold text-primary-foreground"
                >{{ stageLabel(reply.suggested_stage)
                }}<template v-if="reply.suggested_closed_reason">
                    · {{ reasonLabel(reply.suggested_closed_reason) }}</template
                ><template v-if="reply.suggested_step">
                    · {{ stepLabel(reply.suggested_step) }}</template
                ></span
            >
        </span>
        <span class="ml-auto flex gap-2">
            <Button size="sm" @click="acceptReply(reply)"
                ><Check />Accept</Button
            >
            <Button size="sm" variant="outline" @click="dismissReply(reply)"
                ><X />Dismiss</Button
            >
        </span>
    </div>
</template>
