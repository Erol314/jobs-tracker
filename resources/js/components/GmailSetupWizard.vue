<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ExternalLink } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import CopyValue from '@/components/CopyValue.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { update } from '@/routes/email-settings';
import { connect } from '@/routes/gmail';

const props = defineProps<{
    projectId: string | null;
    clientId: string | null;
    hasClientSecret: boolean;
    redirectUri: string;
}>();

const APP_NAME = 'Jobs tracker';
const SCOPE = 'https://www.googleapis.com/auth/gmail.readonly';
const STORAGE_KEY = 'gmail-setup-step';

const steps = [
    'Create a Google Cloud project',
    'Turn on the Gmail API',
    'Set up the app’s sign-in screen',
    'Allow read-only Gmail',
    'Add yourself as a test user',
    'Create the client ID and secret',
    'Connect Gmail',
];
const last = steps.length - 1;

const firstStep = (saved = 1): number => {
    if (props.clientId && props.hasClientSecret) {
        return last;
    }
    if (!props.projectId) {
        return 0;
    }
    return Number.isInteger(saved) && saved >= 1 && saved < last ? saved : 1;
};
const step = ref(firstStep());
// The saved step is read once the page is in the browser: there is no localStorage while it renders on the server.
onMounted(
    () => (step.value = firstStep(Number(localStorage.getItem(STORAGE_KEY)))),
);
watch(step, (s) => localStorage.setItem(STORAGE_KEY, String(s)));

const console_ = (path: string) =>
    `https://console.cloud.google.com/${path}?project=${encodeURIComponent(props.projectId ?? '')}`;

const projectForm = useForm({ google_project_id: props.projectId ?? '' });
const saveProject = () =>
    projectForm.submit(update(), {
        preserveScroll: true,
        onSuccess: () => (step.value = 1),
    });

const clientForm = useForm({
    google_client_id: props.clientId ?? '',
    google_client_secret: '',
});
const saveClient = () =>
    clientForm.submit(update(), {
        preserveScroll: true,
        onSuccess: () => {
            clientForm.reset('google_client_secret');
            step.value = last;
        },
    });
const clientReady = computed(() => !!props.clientId && props.hasClientSecret);
</script>

<template>
    <div
        class="grid gap-4 rounded-md border bg-card p-4 text-sm"
        data-test="gmail-wizard"
    >
        <div>
            <p class="font-medium">Set up Gmail access</p>
            <p class="text-muted-foreground">
                Gmail has no switch that lets another app read your mail. Google
                allows it only through your own "OAuth client", made in a free
                Google Cloud project (no billing). Only you use it, so Google
                does not review it. About 10 minutes, once. Keep this page open
                next to Google's.
            </p>
        </div>

        <ol class="flex flex-wrap gap-1" aria-label="Setup steps">
            <li v-for="(title, i) in steps" :key="title">
                <button
                    type="button"
                    :title="title"
                    :aria-label="`Step ${i + 1}: ${title}`"
                    :aria-current="i === step ? 'step' : undefined"
                    :disabled="i > 0 && !projectId"
                    class="flex size-7 items-center justify-center rounded-full border text-xs disabled:opacity-40"
                    :class="
                        i === step
                            ? 'border-primary bg-primary text-primary-foreground'
                            : i < step
                              ? 'border-primary/20 bg-primary/10 text-primary'
                              : ''
                    "
                    @click="step = i"
                >
                    {{ i + 1 }}
                </button>
            </li>
        </ol>

        <h3 class="text-base font-medium" data-test="wizard-step-title">
            Step {{ step + 1 }} of {{ steps.length }}: {{ steps[step] }}
        </h3>

        <!-- 1. Project -->
        <div v-if="step === 0" class="grid gap-3">
            <ol class="grid list-decimal gap-2 pl-5">
                <li>
                    Open
                    <a
                        class="inline-flex items-center gap-1 underline"
                        href="https://console.cloud.google.com/projectcreate"
                        target="_blank"
                        rel="noopener"
                        >New project in Google Cloud<ExternalLink
                            class="size-3"
                    /></a>
                    , signed in with the Gmail account to watch.
                </li>
                <li>
                    Project name: <CopyValue :value="APP_NAME" /> (any name
                    works). Leave "Location" as it is. Click
                    <span class="font-medium">Create</span>.
                </li>
                <li>
                    Copy the new project's
                    <span class="font-medium">Project ID</span>: the lowercase
                    one with dashes, e.g. <code>jobs-tracker-481302</code>.
                    Google shows it under the name field while creating, and on
                    the project's dashboard ("Project info") after.
                </li>
            </ol>
            <form class="grid gap-2" @submit.prevent="saveProject">
                <Label for="google_project_id">Project ID</Label>
                <div class="flex gap-2">
                    <Input
                        id="google_project_id"
                        v-model="projectForm.google_project_id"
                        autocomplete="off"
                        placeholder="jobs-tracker-481302"
                    />
                    <Button :disabled="projectForm.processing"
                        >Save and continue</Button
                    >
                </div>
                <InputError :message="projectForm.errors.google_project_id" />
            </form>
        </div>

        <!-- 2. Gmail API -->
        <div v-else-if="step === 1" class="grid gap-3">
            <p>
                <a
                    class="inline-flex items-center gap-1 font-medium underline"
                    :href="console_('apis/library/gmail.googleapis.com')"
                    target="_blank"
                    rel="noopener"
                    >Open the Gmail API page for {{ projectId
                    }}<ExternalLink class="size-3"
                /></a>
                and click <span class="font-medium">Enable</span>.
            </p>
            <p class="text-muted-foreground">
                Done when the button says "Manage" instead of "Enable". If
                Google asks you to pick a project, pick {{ projectId }}.
            </p>
        </div>

        <!-- 3. Sign-in screen -->
        <div v-else-if="step === 2" class="grid gap-3">
            <p>
                <a
                    class="inline-flex items-center gap-1 font-medium underline"
                    :href="console_('auth/overview')"
                    target="_blank"
                    rel="noopener"
                    >Open Google Auth Platform<ExternalLink class="size-3"
                /></a>
                and click <span class="font-medium">Get started</span>. A form
                with four parts opens:
            </p>
            <ol class="grid list-decimal gap-2 pl-5">
                <li>
                    <span class="font-medium">App information.</span> App name:
                    <CopyValue :value="APP_NAME" />. User support email: pick
                    your Gmail address. Next.
                </li>
                <li>
                    <span class="font-medium">Audience:</span> choose
                    <span class="font-medium">External</span>. ("Internal" is
                    only for company Google Workspace accounts.) Next.
                </li>
                <li>
                    <span class="font-medium">Contact information:</span> your
                    Gmail address. Next.
                </li>
                <li>
                    <span class="font-medium">Finish:</span> tick the box to
                    agree to the policy, then
                    <span class="font-medium">Continue</span> and
                    <span class="font-medium">Create</span>.
                </li>
            </ol>
            <p class="text-muted-foreground">
                Done when the left menu shows Branding, Audience, Clients and
                Data Access. If the page already shows that menu instead of "Get
                started", this step was done before: go on.
            </p>
        </div>

        <!-- 4. Scope -->
        <div v-else-if="step === 3" class="grid gap-3">
            <ol class="grid list-decimal gap-2 pl-5">
                <li>
                    <a
                        class="inline-flex items-center gap-1 font-medium underline"
                        :href="console_('auth/scopes')"
                        target="_blank"
                        rel="noopener"
                        >Open Data Access<ExternalLink class="size-3"
                    /></a>
                    and click
                    <span class="font-medium">Add or remove scopes</span>.
                </li>
                <li>
                    In the panel's filter box, type
                    <CopyValue value="gmail.readonly" /> and tick the row
                    <code>.../auth/gmail.readonly</code> ("View your email
                    messages and settings"). Only that one.
                </li>
                <li>
                    If it is not in the list, paste the full scope in "Manually
                    add scopes" at the bottom of the panel:
                    <CopyValue :value="SCOPE" /> and click Add to table.
                </li>
                <li>
                    Click <span class="font-medium">Update</span> at the bottom
                    of the panel, then <span class="font-medium">Save</span> on
                    the page.
                </li>
            </ol>
            <p class="text-muted-foreground">
                Done when gmail.readonly is listed under "Your restricted
                scopes". The app only ever reads: it never sends, labels or
                deletes mail.
            </p>
        </div>

        <!-- 5. Test user -->
        <div v-else-if="step === 4" class="grid gap-3">
            <ol class="grid list-decimal gap-2 pl-5">
                <li>
                    <a
                        class="inline-flex items-center gap-1 font-medium underline"
                        :href="console_('auth/audience')"
                        target="_blank"
                        rel="noopener"
                        >Open Audience<ExternalLink class="size-3"
                    /></a>
                    and scroll to <span class="font-medium">Test users</span>.
                </li>
                <li>
                    Click <span class="font-medium">+ Add users</span>, type the
                    Gmail address you will connect, and
                    <span class="font-medium">Save</span>.
                </li>
            </ol>
            <p class="text-muted-foreground">
                Done when your address is in the Test users list. Leave the
                publishing status at "Testing": the "Publish app" button needs a
                home page and privacy policy, which a personal install does not
                have.
            </p>
            <p>
                Why: while the app is in "Testing", Google lets only test users
                sign in ("Access blocked" for anyone else). It also ends the
                access after 7 days. When that happens, this page shows
                <span class="font-medium">Reconnect</span>: one click and
                Google's screen again.
            </p>
        </div>

        <!-- 6. Client -->
        <div v-else-if="step === 5" class="grid gap-3">
            <ol class="grid list-decimal gap-2 pl-5">
                <li>
                    <a
                        class="inline-flex items-center gap-1 font-medium underline"
                        :href="console_('auth/clients/create')"
                        target="_blank"
                        rel="noopener"
                        >Open Create client<ExternalLink class="size-3"
                    /></a>
                    . Application type:
                    <span class="font-medium">Web application</span>. Name:
                    anything, e.g. <CopyValue :value="APP_NAME" />.
                </li>
                <li>
                    Under
                    <span class="font-medium">Authorised redirect URIs</span>,
                    click Add URI and paste: <CopyValue :value="redirectUri" />
                    (Leave "Authorised JavaScript origins" empty.)
                </li>
                <li>
                    Click <span class="font-medium">Create</span>. Google shows
                    the <span class="font-medium">Client ID</span> and
                    <span class="font-medium">Client secret</span>: copy both
                    here. Google may show the secret only this once; you can
                    also download it as JSON there.
                </li>
            </ol>
            <form class="grid gap-3" @submit.prevent="saveClient">
                <div class="grid content-start gap-2">
                    <Label for="google_client_id">Client ID</Label>
                    <Input
                        id="google_client_id"
                        v-model="clientForm.google_client_id"
                        autocomplete="off"
                        placeholder="123456789012-abc….apps.googleusercontent.com"
                    />
                    <InputError :message="clientForm.errors.google_client_id" />
                </div>
                <div class="grid content-start gap-2">
                    <Label for="google_client_secret">Client secret</Label>
                    <Input
                        id="google_client_secret"
                        v-model="clientForm.google_client_secret"
                        type="password"
                        autocomplete="off"
                        :placeholder="
                            hasClientSecret
                                ? 'A secret is saved. Leave empty to keep it.'
                                : 'GOCSPX-…'
                        "
                    />
                    <p class="text-xs text-muted-foreground">
                        Stored encrypted and never shown again.
                    </p>
                    <InputError
                        :message="clientForm.errors.google_client_secret"
                    />
                </div>
                <div>
                    <Button
                        :disabled="
                            clientForm.processing ||
                            (!hasClientSecret &&
                                !clientForm.google_client_secret)
                        "
                        >Save and continue</Button
                    >
                </div>
            </form>
        </div>

        <!-- 7. Connect -->
        <div v-else class="grid gap-3">
            <template v-if="clientReady">
                <p>
                    Click Connect Gmail. Google then asks you to allow access:
                </p>
                <ol class="grid list-decimal gap-2 pl-5">
                    <li>Choose the Gmail account to watch.</li>
                    <li>
                        "Google hasn't verified this app": expected for an app
                        only you use. Click
                        <span class="font-medium">Advanced</span>, then
                        <span class="font-medium"
                            >Go to {{ APP_NAME }} (unsafe)</span
                        >.
                    </li>
                    <li>
                        If Google shows a checkbox for "View your email messages
                        and settings", tick it. Then
                        <span class="font-medium">Continue</span>.
                    </li>
                </ol>
                <p class="text-muted-foreground">
                    Google then sends you back here, and "Connected" appears at
                    the top.
                </p>
                <div>
                    <!-- Google does not show itself inside a window of the Windows 95 desktop. -->
                    <Button as="a" :href="connect().url" target="_top"
                        >Connect Gmail</Button
                    >
                </div>
            </template>
            <p v-else>
                The client ID and secret are missing:
                <button type="button" class="underline" @click="step = 5">
                    go back to step 6
                </button>
                .
            </p>
        </div>

        <div class="flex justify-between border-t pt-3">
            <Button
                type="button"
                variant="outline"
                size="sm"
                :disabled="step === 0"
                @click="step--"
                >Back</Button
            >
            <Button
                v-if="step > 0 && step < 5"
                type="button"
                size="sm"
                @click="step++"
                >Done, next step</Button
            >
        </div>
    </div>
</template>
