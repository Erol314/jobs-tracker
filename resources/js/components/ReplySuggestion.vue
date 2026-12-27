<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Mail } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { stepLabel } from '@/lib/stages';
import { show as showJob } from '@/routes/jobs';
import { accept, dismiss } from '@/routes/replies';

export type ReplyRow = {
    id: number;
    from: string;
    subject: string | null;
    snippet: string | null;
    received_at: string;
    category: string | null;
    category_key: string | null;
    summary: string | null;
    job: {
        id: number;
        title: string | null;
        company: string | null;
        stage: string;
        source: string;
        source_name: string;
    } | null;
    suggested_stage: string | null;
    suggested_closed_reason: string | null;
    suggested_step: string | null;
    web_url: string | null;
    provider_label: string | null;
    error: string | null;
    waiting: boolean;
    running: boolean;
};

defineProps<{ reply: ReplyRow; showJobLink?: boolean }>();

const label = (v: string | null) => (v ?? '').replaceAll('_', ' ');
const date = (v: string) => new Date(v).toLocaleDateString();
const post = (route: { url: string; method: 'post' }) =>
    router.visit(route, { preserveScroll: true });
</script>

<template>
    <div
        class="grid gap-1 rounded-md border bg-card p-3 text-sm"
        data-test="reply"
    >
        <div class="flex flex-wrap items-baseline gap-x-2">
            <Mail class="size-4 self-center text-muted-foreground" />
            <span class="font-medium">{{
                reply.category ?? 'Not sorted'
            }}</span>
            <span class="text-muted-foreground"
                >{{ reply.from }} · {{ date(reply.received_at) }}</span
            >
            <Link
                v-if="showJobLink && reply.job"
                :href="showJob(reply.job.id)"
                class="underline"
                >{{ reply.job.title }} at {{ reply.job.company }}</Link
            >
        </div>
        <p v-if="reply.summary">{{ reply.summary }}</p>
        <p v-else-if="reply.subject" class="text-muted-foreground">
            {{ reply.subject }}
        </p>
        <p v-if="reply.error" class="text-destructive">{{ reply.error }}</p>
        <div class="mt-1 flex flex-wrap items-center gap-2">
            <template v-if="reply.suggested_stage">
                <span
                    v-if="
                        reply.suggested_step &&
                        reply.job?.stage === reply.suggested_stage
                    "
                    >Mark as
                    <span class="font-medium">{{
                        stepLabel(reply.suggested_step)
                    }}</span
                    >?</span
                >
                <span v-else
                    >Move to
                    <span class="font-medium">{{
                        label(reply.suggested_stage)
                    }}</span
                    ><template v-if="reply.suggested_closed_reason">
                        ({{ label(reply.suggested_closed_reason) }})</template
                    ><template v-if="reply.suggested_step">
                        · {{ stepLabel(reply.suggested_step) }}</template
                    >?</span
                >
                <Button size="sm" @click="post(accept(reply.id))"
                    >Accept</Button
                >
                <Button
                    size="sm"
                    variant="outline"
                    @click="post(dismiss(reply.id))"
                    >Dismiss</Button
                >
            </template>
            <a
                v-if="reply.web_url"
                :href="reply.web_url"
                target="_blank"
                rel="noopener"
                class="text-muted-foreground underline"
                >Open in {{ reply.provider_label }}</a
            >
        </div>
    </div>
</template>
