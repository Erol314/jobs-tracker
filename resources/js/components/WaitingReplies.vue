<script setup lang="ts">
import { Link, router, usePoll } from '@inertiajs/vue3';
import { Clock, Mail } from '@lucide/vue';
import { computed, watch } from 'vue';
import CopyValue from '@/components/CopyValue.vue';
import type { ReplyRow } from '@/components/ReplySuggestion.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { show as showJob } from '@/routes/jobs';
import { sort } from '@/routes/replies';

const props = defineProps<{
    replies: ReplyRow[];
    assessmentMode: 'api' | 'claude_code';
    showJobLink?: boolean;
}>();

const running = computed(() => props.replies.some((r) => r.running));
const date = (v: string) => new Date(v).toLocaleDateString();
const plural = (n: number) => (n === 1 ? 'email' : 'emails');

// Reload every 3 s while Claude reads them, so the verdicts show up on their own.
const poll = usePoll(3000, {}, { autoStart: false, keepAlive: false });
watch(running, (on) => (on ? poll.start() : poll.stop()), { immediate: true });

const sortNow = () => router.post(sort().url, {}, { preserveScroll: true });
</script>

<template>
    <div
        v-if="replies.length"
        class="flex gap-3 rounded-md border p-3 text-sm"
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
            <ul class="space-y-1">
                <li
                    v-for="r in replies"
                    :key="r.id"
                    class="flex flex-wrap items-baseline gap-x-2"
                >
                    <Mail class="size-3.5 self-center text-muted-foreground" />
                    <span class="font-medium">{{ r.from }}</span>
                    <span class="text-muted-foreground">{{
                        date(r.received_at)
                    }}</span>
                    <span>{{ r.subject ?? '(no subject)' }}</span>
                    <Link
                        v-if="showJobLink && r.job"
                        :href="showJob(r.job.id)"
                        class="text-muted-foreground underline"
                        >probably {{ r.job.title }} at {{ r.job.company }}</Link
                    >
                    <a
                        v-if="r.web_url"
                        :href="r.web_url"
                        target="_blank"
                        rel="noopener"
                        class="text-muted-foreground underline"
                        >Open in {{ r.provider_label }}</a
                    >
                    <span v-if="r.error" class="basis-full text-red-600"
                        >Last try: {{ r.error }}</span
                    >
                </li>
            </ul>
            <p v-if="running" class="text-muted-foreground">
                It usually takes a minute or two. The result appears here on its
                own.
            </p>
            <template v-else>
                <Button size="sm" data-test="sort-replies" @click="sortNow"
                    >Sort now</Button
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
