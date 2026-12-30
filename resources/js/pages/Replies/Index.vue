<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CircleAlert, Mail, RefreshCw } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import RepliesByJob from '@/components/replies/RepliesByJob.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import WaitingReplies from '@/components/WaitingReplies.vue';
import type { RepliesProps } from '@/composables/useReplies';
import { ago, linkClass } from '@/composables/useSources';
import { useActivityReload } from '@/composables/useActivity';
import { edit as editEmail } from '@/routes/email-settings';
import { check } from '@/routes/mail';
import { index } from '@/routes/replies';

const props = defineProps<RepliesProps>();

// Replies Claude has sorted show up on their own.
useActivityReload();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Replies', href: index() }] },
});

const description =
    'Emails about your applications, sorted by Claude. Nothing moves on the board until you accept it.';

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

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading title="Replies" :description="description" />
            <div class="flex flex-wrap items-center gap-2">
                <Button
                    v-if="account"
                    :disabled="checking"
                    data-test="check-mail"
                    @click="checkNow"
                >
                    <Spinner v-if="checking" />
                    <RefreshCw v-else />
                    {{ checking ? 'Checking…' : 'Check now' }}
                </Button>
            </div>
        </div>

        <div
            v-if="!account"
            class="flex items-center gap-3 rounded-2xl border border-dashed p-5 text-sm"
        >
            <Mail class="size-6 text-danger" />
            <p>
                No mailbox is connected.
                <Link :href="editEmail()" :class="linkClass"
                    >Connect one in Settings → Email</Link
                >
                to see replies to your applications here.
            </p>
        </div>
        <div
            v-else-if="account.last_error"
            class="flex items-center gap-3 rounded-xl border border-destructive/40 bg-destructive/5 px-4 py-3 text-sm"
            data-test="mail-error"
        >
            <CircleAlert class="size-5 shrink-0 text-destructive" />
            <p class="flex-1">
                <span class="font-medium">Last check failed:</span>
                {{ account.last_error }}
            </p>
            <Link :href="editEmail()" :class="linkClass">Reconnect</Link>
        </div>
        <div
            v-else
            class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl border bg-card px-4 py-2.5 text-sm shadow-xs"
            data-test="mail-status"
        >
            <span class="inline-flex items-center gap-2 font-medium">
                <Mail class="size-4 text-danger" />{{ account.email }}
            </span>
            <span class="text-muted-foreground" title="Checked every hour">
                <span
                    class="mr-1 inline-block size-2 rounded-full bg-success"
                    aria-hidden="true"
                />{{
                    account.last_synced_at
                        ? `Checked ${ago(account.last_synced_at)}`
                        : 'Not checked yet'
                }}</span
            >
            <span v-if="account.last_check_result" class="text-muted-foreground"
                >· {{ account.last_check_result }}</span
            >
        </div>

        <WaitingReplies
            :replies="waiting"
            :assessment-mode="assessmentMode"
            show-job-link
        />

        <RepliesByJob v-if="account" v-bind="props" />
    </div>
</template>
