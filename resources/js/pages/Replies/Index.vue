<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { RefreshCw } from '@lucide/vue';
import { ref } from 'vue';
import ReplySuggestion from '@/components/ReplySuggestion.vue';
import type { ReplyRow } from '@/components/ReplySuggestion.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import WaitingReplies from '@/components/WaitingReplies.vue';
import { ago } from '@/composables/useSources';
import { edit as editEmail } from '@/routes/email-settings';
import { check } from '@/routes/mail';
import { index } from '@/routes/replies';

defineProps<{
    account: {
        email: string;
        provider: string;
        last_check_result: string | null;
        last_synced_at: string | null;
        last_error: string | null;
    } | null;
    pending: ReplyRow[];
    recent: ReplyRow[];
    unmatched: ReplyRow[];
    waiting: ReplyRow[];
    assessmentMode: 'api' | 'claude_code';
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Replies', href: index() }] },
});

const checking = ref(false);

// The check runs while the owner waits; the answer comes back as a toast and the page reloads on Replies.
const checkNow = () =>
    router.post(
        check(),
        {},
        {
            preserveScroll: true,
            onStart: () => (checking.value = true),
            onFinish: () => (checking.value = false),
        },
    );
</script>

<template>
    <Head title="Replies" />

    <div class="flex max-w-3xl flex-col gap-6 p-4">
        <div class="flex items-center justify-between gap-4">
            <h1 class="text-lg font-semibold">Replies</h1>
            <Button
                v-if="account"
                size="sm"
                variant="outline"
                :disabled="checking"
                data-test="check-mail"
                @click="checkNow"
            >
                <Spinner v-if="checking" />
                <RefreshCw v-else />
                {{ checking ? 'Checking…' : 'Check now' }}
            </Button>
        </div>

        <p v-if="!account" class="text-sm">
            No mailbox is connected.
            <Link :href="editEmail()" class="underline"
                >Connect one in Settings → Email</Link
            >
            to see replies to your applications here.
        </p>
        <p
            v-else-if="account.last_error"
            class="text-sm text-destructive"
            data-test="mail-error"
        >
            Last check failed: {{ account.last_error }}
            <Link :href="editEmail()" class="underline"
                >Reconnect in Settings → Email</Link
            >
        </p>
        <p v-else class="text-sm text-muted-foreground" data-test="mail-status">
            From {{ account.email }} ({{ account.provider }}) ·
            <span title="Checked every hour">{{
                account.last_synced_at
                    ? `checked ${ago(account.last_synced_at)}`
                    : 'not checked yet'
            }}</span>
            <template v-if="account.last_check_result">
                · {{ account.last_check_result }}</template
            >
        </p>

        <WaitingReplies
            :replies="waiting"
            :assessment-mode="assessmentMode"
            show-job-link
        />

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
