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
            <details
                class="group rounded-md bg-muted p-4 text-sm"
                :open="!account"
            >
                <summary class="cursor-pointer font-medium">
                    How to get a client ID and secret (once, about 10 minutes)
                </summary>

                <div class="mt-3 grid gap-3">
                    <p>
                        <span class="font-medium">Why Google Cloud?</span>
                        Gmail has no switch that lets another app read your
                        mail. Google allows it only through an
                        <em>OAuth client</em>: an app identity that you create
                        in a Google Cloud project, and that you then allow to
                        read your mail. It is free and needs no billing account.
                        Because the client is yours and only you use it, Google
                        does not need to review it.
                    </p>

                    <ol class="grid list-decimal gap-2 pl-5">
                        <li>
                            <span class="font-medium">Create a project.</span>
                            Open the
                            <a
                                class="underline"
                                href="https://console.cloud.google.com/projectcreate"
                                target="_blank"
                                rel="noopener"
                                >Google Cloud console</a
                            >, signed in with the Gmail account to watch. Any
                            name works, e.g. "Jobs tracker".
                        </li>
                        <li>
                            <span class="font-medium"
                                >Turn on the Gmail API</span
                            >
                            for that project:
                            <a
                                class="underline"
                                href="https://console.cloud.google.com/apis/library/gmail.googleapis.com"
                                target="_blank"
                                rel="noopener"
                                >Gmail API</a
                            >
                            → Enable.
                        </li>
                        <li>
                            <span class="font-medium"
                                >Describe the app to Google</span
                            >
                            in
                            <a
                                class="underline"
                                href="https://console.cloud.google.com/auth/overview"
                                target="_blank"
                                rel="noopener"
                                >Google Auth Platform</a
                            >
                            (older consoles call it "OAuth consent screen"):
                            <ul class="mt-1 list-disc pl-5">
                                <li>
                                    Get started: an app name, your address as
                                    support and contact email, audience
                                    <span class="font-medium">External</span>.
                                </li>
                                <li>
                                    Data Access → Add or remove scopes: tick
                                    <code class="font-mono"
                                        >.../auth/gmail.readonly</code
                                    >
                                    (read-only Gmail). Nothing else.
                                </li>
                                <li>
                                    Audience →
                                    <span class="font-medium">Publish app</span
                                    >, so the status is "In production". While
                                    it is "Testing", Google ends the access
                                    every 7 days and you would have to connect
                                    again.
                                </li>
                            </ul>
                        </li>
                        <li>
                            <span class="font-medium">Create the client:</span>
                            Clients → Create client → type
                            <span class="font-medium">Web application</span>.
                            Under "Authorized redirect URIs", add this address
                            (where Google sends you back after you allow
                            access):
                            <div class="mt-1 flex items-start gap-2">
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
                            Google then shows the client ID and secret: paste
                            them below and save.
                        </li>
                        <li>
                            <span class="font-medium">Connect Gmail.</span>
                            Google warns that it "hasn't verified this app".
                            That is expected for a personal app: choose Advanced
                            → Go to … (unsafe), then allow read access.
                        </li>
                    </ol>

                    <p class="text-muted-foreground">
                        What the app reads: only mail that names a company you
                        applied to, since your earliest open application. It
                        keeps the sender, subject, date and Gmail's short
                        preview; Claude reads the text once and it is not
                        stored. To stop it, click Disconnect, or remove the app
                        at
                        <a
                            class="underline"
                            href="https://myaccount.google.com/permissions"
                            target="_blank"
                            rel="noopener"
                            >myaccount.google.com/permissions</a
                        >.
                    </p>
                </div>
            </details>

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
