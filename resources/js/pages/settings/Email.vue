<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit, update } from '@/routes/email-settings';
import { check, connect, disconnect } from '@/routes/gmail';

const props = defineProps<{
    settings: { google_client_id: string | null; has_client_secret: boolean };
    redirectUri: string;
    account: {
        email: string;
        last_synced_at: string | null;
        last_error: string | null;
    } | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Email settings', href: edit() }] },
});

const form = useForm({
    google_client_id: props.settings.google_client_id ?? '',
    google_client_secret: '',
});
const submit = () =>
    form.submit(update(), {
        onSuccess: () => form.reset('google_client_secret'),
    });

const copied = ref(false);
const copy = async () => {
    await navigator.clipboard.writeText(props.redirectUri);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
};

const lastChecked = (iso: string | null) =>
    iso ? new Date(iso).toLocaleString() : 'not yet';

const disconnectGmail = () => {
    if (confirm('Disconnect Gmail? The app stops checking for replies.')) {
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
            description="Watch Gmail for replies to your applications. Read-only: the app never sends, labels or deletes mail, and never stores email bodies."
        />

        <div
            v-if="account"
            class="grid gap-3 rounded-md border p-4 text-sm"
            data-test="gmail-account"
        >
            <p>
                Connected: <span class="font-medium">{{ account.email }}</span>
            </p>
            <p class="text-muted-foreground">
                Checked every hour. Last check:
                {{ lastChecked(account.last_synced_at) }}.
            </p>
            <p v-if="account.last_error" class="text-destructive">
                {{ account.last_error }}
            </p>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="account.last_error"
                    as="a"
                    :href="connect().url"
                    size="sm"
                    >Reconnect Gmail</Button
                >
                <Button
                    v-else
                    type="button"
                    size="sm"
                    @click="router.visit(check())"
                    >Check now</Button
                >
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    @click="disconnectGmail"
                    >Disconnect</Button
                >
            </div>
        </div>

        <form class="space-y-6" @submit.prevent="submit">
            <div class="grid gap-2 rounded-md bg-muted p-4 text-sm">
                <p class="font-medium">
                    Uses your own Google OAuth client (set up once)
                </p>
                <ol class="list-decimal space-y-1 pl-5">
                    <li>
                        In Google Cloud, create a project and enable the Gmail
                        API.
                    </li>
                    <li>
                        OAuth consent screen: External, scope
                        <code class="font-mono">gmail.readonly</code>, then
                        <span class="font-medium">Publish app</span>. While it
                        is in "Testing", Google ends the access every 7 days.
                    </li>
                    <li>
                        Credentials → OAuth client ID → Web application, with
                        this redirect URI:
                    </li>
                </ol>
                <div class="flex items-start gap-2">
                    <code
                        class="flex-1 rounded bg-background px-2 py-1 font-mono text-xs break-all"
                        >{{ redirectUri }}</code
                    >
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="copy"
                        >{{ copied ? 'Copied' : 'Copy' }}</Button
                    >
                </div>
                <p class="text-muted-foreground">
                    The README has the full steps, under "Watching Gmail for
                    replies".
                </p>
            </div>

            <div class="grid gap-2">
                <Label for="google_client_id">Client ID</Label>
                <Input
                    id="google_client_id"
                    v-model="form.google_client_id"
                    autocomplete="off"
                    placeholder="….apps.googleusercontent.com"
                />
                <InputError :message="form.errors.google_client_id" />
            </div>
            <div class="grid gap-2">
                <Label for="google_client_secret">Client secret</Label>
                <Input
                    id="google_client_secret"
                    v-model="form.google_client_secret"
                    type="password"
                    autocomplete="off"
                    :placeholder="
                        settings.has_client_secret
                            ? 'A secret is saved. Leave empty to keep it.'
                            : 'GOCSPX-…'
                    "
                />
                <p class="text-xs text-muted-foreground">
                    Stored encrypted and never shown again.
                </p>
                <InputError :message="form.errors.google_client_secret" />
            </div>
            <div class="flex flex-wrap gap-2">
                <Button :disabled="form.processing">Save</Button>
                <Button
                    v-if="
                        !account &&
                        settings.google_client_id &&
                        settings.has_client_secret
                    "
                    as="a"
                    :href="connect().url"
                    variant="outline"
                    >Connect Gmail</Button
                >
            </div>
        </form>
    </div>
</template>
