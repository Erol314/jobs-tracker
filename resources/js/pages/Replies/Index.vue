<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import ReplySuggestion from '@/components/ReplySuggestion.vue';
import type { ReplyRow } from '@/components/ReplySuggestion.vue';
import { edit as editEmail } from '@/routes/email-settings';
import { index } from '@/routes/replies';

defineProps<{
    account: {
        email: string;
        provider: string;
        last_check_result: string | null;
    } | null;
    pending: ReplyRow[];
    recent: ReplyRow[];
    unmatched: ReplyRow[];
    waiting: number;
    assessmentMode: 'api' | 'claude_code';
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Replies', href: index() }] },
});
</script>

<template>
    <Head title="Replies" />

    <div class="flex max-w-3xl flex-col gap-6 p-4">
        <h1 class="text-lg font-semibold">Replies</h1>

        <p v-if="!account" class="text-sm">
            No mailbox is connected.
            <Link :href="editEmail()" class="underline"
                >Connect one in Settings → Email</Link
            >
            to see replies to your applications here.
        </p>
        <p v-else class="text-sm text-muted-foreground">
            From {{ account.email }} ({{ account.provider }}), checked every
            hour.
            <template v-if="account.last_check_result"
                >Last check: {{ account.last_check_result }}</template
            >
            <template v-if="waiting">
                {{ waiting }} reply(ies) waiting for Claude.<template
                    v-if="assessmentMode === 'claude_code'"
                >
                    In Claude Code, type
                    <code class="font-mono"
                        >/mcp__jobs-tracker__check-replies</code
                    >.</template
                ></template
            >
        </p>

        <section class="grid gap-2">
            <h2 class="font-medium">Waiting for you</h2>
            <p v-if="!pending.length" class="text-sm text-muted-foreground">
                No stage changes to review.
            </p>
            <ReplySuggestion
                v-for="r in pending"
                :key="r.id"
                :reply="r"
                show-job-link
            />
        </section>

        <section class="grid gap-2">
            <h2 class="font-medium">Recent replies</h2>
            <p v-if="!recent.length" class="text-sm text-muted-foreground">
                None in the last 30 days.
            </p>
            <ReplySuggestion
                v-for="r in recent"
                :key="r.id"
                :reply="{ ...r, suggested_stage: null }"
                show-job-link
            />
        </section>

        <section v-if="unmatched.length" class="grid gap-2">
            <h2 class="font-medium">Not matched to a job</h2>
            <ReplySuggestion v-for="r in unmatched" :key="r.id" :reply="r" />
        </section>
    </div>
</template>
