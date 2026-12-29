<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ExternalLink, KeyRound } from '@lucide/vue';
import { useLocalStorage } from '@vueuse/core';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    destroy as removeKey,
    update as saveKey,
} from '@/routes/sources/himalayas-key';

const props = defineProps<{ hasKey: boolean }>();

const DISMISS_KEY = 'himalayas-key-not-now';
const steps = [
    'Create a free developer account',
    'Create an API key',
    'Paste the key here',
];

// closed: the short explanation; open: the wizard. "Not now" shrinks the explanation to one line.
const open = ref(false);
const step = ref(0);
// Read once mounted: there is no localStorage while the page renders on the server.
const dismissed = useLocalStorage<string>(DISMISS_KEY, '', {
    initOnMounted: true,
});
const notNow = computed({
    get: () => dismissed.value === '1',
    set: (v) => (dismissed.value = v ? '1' : ''),
});

const start = () => {
    step.value = 0;
    open.value = true;
};

const form = useForm({ api_key: '' });
const save = () =>
    form.submit(saveKey(), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            open.value = false;
        },
    });
const remove = () =>
    router.delete(removeKey().url, {
        preserveScroll: true,
        onBefore: () =>
            confirm(
                'Remove the API key? Himalayas will be read with the shared public limit again.',
            ),
    });
</script>

<template>
    <div class="text-sm" data-test="himalayas-key">
        <!-- Key saved -->
        <p
            v-if="hasKey && !open"
            class="flex flex-wrap items-center gap-x-2 gap-y-1 text-muted-foreground"
        >
            <KeyRound class="size-4 text-primary" />
            <span
                >Using your free API key: 60 requests a minute for this
                app.</span
            >
            <button type="button" class="underline" @click="start">
                Replace
            </button>
            <button type="button" class="underline" @click="remove">
                Remove
            </button>
        </p>

        <!-- No key, explanation dismissed -->
        <p
            v-else-if="!open && notNow"
            class="flex flex-wrap items-center gap-x-2 text-muted-foreground"
        >
            No API key: shared public limit.
            <button type="button" class="underline" @click="notNow = false">
                About API keys
            </button>
        </p>

        <!-- No key: both ways explained -->
        <div
            v-else-if="!open"
            class="grid gap-2 rounded-md border border-dashed p-3"
        >
            <p>
                <span class="font-medium">Works without an account.</span>
                Himalayas is then read on the limit it shares with every caller
                without a key. On busy days it may refuse some requests; the
                fetch then keeps what it already read and the next run goes on.
            </p>
            <p class="text-muted-foreground">
                A <span class="font-medium text-foreground">free</span> API key
                (no card, no payment) gives this app its own limit: 60 requests
                a minute, 10,000 a day; a full fetch here makes about 50
                requests. Setting it up takes about 2 minutes, once.
            </p>
            <div class="flex flex-wrap gap-2">
                <Button size="sm" variant="outline" @click="start"
                    ><KeyRound />Add a free API key</Button
                >
                <Button size="sm" variant="ghost" @click="notNow = true"
                    >Not now, keep it as it is</Button
                >
            </div>
        </div>

        <!-- Wizard -->
        <div
            v-else
            class="grid gap-4 rounded-md border bg-background p-4"
            data-test="himalayas-key-wizard"
        >
            <ol class="flex flex-wrap gap-1" aria-label="Setup steps">
                <li v-for="(title, i) in steps" :key="title">
                    <button
                        type="button"
                        :title="title"
                        class="flex size-7 items-center justify-center rounded-full border text-xs"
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

            <div v-if="step === 0" class="grid gap-3">
                <p>
                    <a
                        class="inline-flex items-center gap-1 font-medium underline"
                        href="https://himalayas.app/signup/developer"
                        target="_blank"
                        rel="noopener"
                        >Open Himalayas' developer sign-up<ExternalLink
                            class="size-3"
                    /></a>
                    and create an account (email or Google). It is free: no
                    card, no plan to pick.
                </p>
                <p class="text-muted-foreground">
                    Already have a Himalayas account? Sign in instead and go on.
                </p>
            </div>

            <div v-else-if="step === 1" class="grid gap-3">
                <ol class="grid list-decimal gap-2 pl-5">
                    <li>
                        <a
                            class="inline-flex items-center gap-1 font-medium underline"
                            href="https://himalayas.app/api-keys"
                            target="_blank"
                            rel="noopener"
                            >Open your API keys<ExternalLink class="size-3"
                        /></a>
                        and create a new key. Name: anything, e.g.
                        <code>jobs tracker</code>.
                    </li>
                    <li>
                        Copy the key. Keep it to yourself: it counts toward your
                        account's daily limit.
                    </li>
                </ol>
            </div>

            <form v-else class="grid gap-2" @submit.prevent="save">
                <Label for="himalayas_api_key">API key</Label>
                <div class="flex gap-2">
                    <Input
                        id="himalayas_api_key"
                        v-model="form.api_key"
                        type="password"
                        autocomplete="off"
                        placeholder="Paste the key"
                    />
                    <Button :disabled="form.processing || !form.api_key"
                        >Check and save</Button
                    >
                </div>
                <p class="text-xs text-muted-foreground">
                    The app asks Himalayas whether the key works before saving
                    it. Stored encrypted and never shown again.
                </p>
                <InputError :message="form.errors.api_key" />
            </form>

            <div class="flex gap-2">
                <Button v-if="step < steps.length - 1" size="sm" @click="step++"
                    >Next</Button
                >
                <Button size="sm" variant="ghost" @click="open = false"
                    >Cancel</Button
                >
            </div>
        </div>
    </div>
</template>
