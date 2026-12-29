<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import GmailSetupWizard from '@/components/GmailSetupWizard.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { edit } from '@/routes/email-settings';
import { connect } from '@/routes/gmail';
import { check, disconnect } from '@/routes/mail';

const props = defineProps<{
    settings: {
        google_project_id: string | null;
        google_client_id: string | null;
        has_client_secret: boolean;
    };
    redirectUri: string;
    account: {
        email: string;
        provider: string;
        last_synced_at: string | null;
        last_error: string | null;
        last_check_result: string | null;
    } | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Email settings', href: edit() }] },
});

const showSetup = ref(props.account === null);

const lastChecked = (iso: string | null) =>
    iso ? new Date(iso).toLocaleString() : 'not yet';

// The check runs while the owner waits; the answer comes back as a toast.
const checking = ref(false);
const checkNow = () =>
    router.visit(check(), {
        preserveScroll: true,
        onStart: () => (checking.value = true),
        onFinish: () => (checking.value = false),
    });

const disconnectMail = () => {
    if (confirm('Disconnect? The app stops checking for replies.')) {
        router.visit(disconnect());
    }
};
</script>

<template>
    <Head title="Email settings" />

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Email"
            description="Watch your mailbox for replies to your applications. Read-only: the app never sends, labels or deletes mail, and never stores email bodies."
        />

        <div
            v-if="account"
            class="grid gap-3 rounded-md border bg-card p-4 text-sm"
            data-test="mail-account"
        >
            <p>
                Connected ({{ account.provider }}):
                <span class="font-medium">{{ account.email }}</span>
            </p>
            <p class="text-muted-foreground">
                Checked every hour. Last check:
                {{ lastChecked(account.last_synced_at) }}.
                <span
                    v-if="account.last_check_result"
                    data-test="last-check-result"
                    >{{ account.last_check_result }}</span
                >
            </p>
            <p v-if="account.last_error" class="text-destructive">
                {{ account.last_error }}
            </p>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="account.last_error"
                    as="a"
                    :href="connect().url"
                    target="_top"
                    size="sm"
                    >Reconnect</Button
                >
                <Button
                    v-else
                    type="button"
                    size="sm"
                    :disabled="checking"
                    @click="checkNow"
                    >{{ checking ? 'Checking…' : 'Check now' }}</Button
                >
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    @click="disconnectMail"
                    >Disconnect</Button
                >
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    @click="showSetup = !showSetup"
                    >{{ showSetup ? 'Hide' : 'Show' }} setup steps</Button
                >
            </div>
        </div>

        <template v-if="showSetup">
            <p v-if="!account" class="text-sm">
                Supported mailbox: <span class="font-medium">Gmail</span>. Other
                providers can be added; see "Mail providers" in the README.
            </p>
            <GmailSetupWizard
                :project-id="settings.google_project_id"
                :client-id="settings.google_client_id"
                :has-client-secret="settings.has_client_secret"
                :redirect-uri="redirectUri"
            />
        </template>
    </div>
</template>
