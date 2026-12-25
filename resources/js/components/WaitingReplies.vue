<script setup lang="ts">
import { router, usePoll } from '@inertiajs/vue3';
import { Clock, Sparkles } from '@lucide/vue';
import { computed, watch } from 'vue';
import CopyValue from '@/components/CopyValue.vue';
import CompanyAvatar from '@/components/replies/CompanyAvatar.vue';
import JobLink from '@/components/replies/JobLink.vue';
import OpenInMail from '@/components/replies/OpenInMail.vue';
import type { ReplyRow } from '@/components/ReplySuggestion.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { dateShort } from '@/composables/useReplies';
import { sort } from '@/routes/replies';

const props = defineProps<{
    replies: ReplyRow[];
    assessmentMode: 'api' | 'claude_code';
    showJobLink?: boolean;
}>();

const running = computed(() => props.replies.some((r) => r.running));
const plural = (n: number) => (n === 1 ? 'email' : 'emails');

// Reload every 3 s while Claude reads them, so the verdicts show up on their own.
const poll = usePoll(3000, {}, { autoStart: false, keepAlive: false });
watch(running, (on) => (on ? poll.start() : poll.stop()), { immediate: true });

const sortNow = () => router.post(sort().url, {}, { preserveScroll: true });
</script>

<template>
    <div
        v-if="replies.length"
        class="flex gap-3 rounded-2xl border p-4 text-sm shadow-sm"
        :class="
            running
                ? 'border-sky-500/50 bg-sky-500/10'
                : 'border-amber-500/50 bg-amber-500/10'
        "
        data-test="waiting-replies"
    >
        <Spinner v-if="running" class="mt-0.5 size-4 shrink-0 text-sky-600" />
        <Clock v-else class="mt-0.5 size-4 shrink-0 text-amber-600" />
        <div class="flex-1 space-y-2">
            <p class="font-medium">
                <template v-if="running"
                    >Claude is reading {{ replies.length }}
                    {{ plural(replies.length) }}…</template
                >
                <template v-else
                    >{{ replies.length }} {{ plural(replies.length) }} found,
                    not read by Claude yet</template
                >
            </p>
            <ul class="grid gap-2">
                <li
                    v-for="r in replies"
                    :key="r.id"
                    class="flex items-center gap-3 rounded-lg bg-background/70 p-2"
                >
                    <CompanyAvatar :name="r.job?.company ?? r.from" />
                    <div class="grid min-w-0 flex-1 gap-0.5">
                        <p class="flex flex-wrap items-baseline gap-x-2">
                            <span class="font-medium">{{ r.from }}</span>
                            <span class="text-xs text-muted-foreground">{{
                                dateShort(r.received_at)
                            }}</span>
                        </p>
                        <p class="truncate">
                            {{ r.subject ?? '(no subject)' }}
                        </p>
                        <p
                            v-if="showJobLink && r.job"
                            class="flex items-center gap-1 text-xs"
                        >
                            <span class="text-muted-foreground">probably</span>
                            <JobLink :job="r.job" with-company />
                        </p>
                        <p v-if="r.error" class="text-red-600">
                            Last try: {{ r.error }}
                        </p>
                    </div>
                    <OpenInMail :reply="r" compact />
                </li>
            </ul>
            <p v-if="running" class="text-muted-foreground">
                It usually takes a minute or two. The result appears here on its
                own.
            </p>
            <template v-else>
                <Button size="sm" data-test="sort-replies" @click="sortNow"
                    ><Sparkles />Sort now</Button
                >
                <p
                    v-if="assessmentMode === 'claude_code'"
                    class="text-muted-foreground"
                >
                    Runs Claude Code on this computer with your subscription. Or
                    type this in Claude Code yourself:
                    <CopyValue value="/mcp__jobs-tracker__check-replies" />
                </p>
            </template>
        </div>
    </div>
</template>
