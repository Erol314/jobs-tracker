<script setup lang="ts">
import { Form, Head, setLayoutProps, useForm } from '@inertiajs/vue3';
import { ref, watchEffect } from 'vue';
import {
    index as confirmOptions,
    store as confirmStore,
} from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyConfirmationController';
import EmailCodeForm from '@/components/EmailCodeForm.vue';
import InputError from '@/components/InputError.vue';
import PasskeyVerify from '@/components/PasskeyVerify.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { codeSentTo } from '@/lib/codeSentTo';
import { confirm, sendConfirmation } from '@/routes/email-code';
import { store } from '@/routes/password/confirm';

const props = defineProps<{
    code: { email: string; resendIn: number } | null;
    reachesInbox: boolean;
    hasPassword: boolean;
    hasPasskeys: boolean;
}>();

const form = useForm({});
const usePassword = ref(props.hasPassword && !props.code);
const askForCode = () =>
    form.submit(sendConfirmation(), {
        onSuccess: () => (usePassword.value = false),
    });

watchEffect(() =>
    setLayoutProps({
        title: 'Confirm that it is you',
        description:
            props.code && !usePassword.value
                ? codeSentTo(props.code.email, props.reachesInbox, true)
                : 'The next page can change how you sign in.',
    }),
);
</script>

<template>
    <Head title="Confirm that it is you" />

    <EmailCodeForm
        v-if="code && !usePassword"
        :code="code"
        :check="confirm()"
        :resend="sendConfirmation()"
        button="Confirm"
        :in-terminal="!reachesInbox"
    >
        <Button
            v-if="hasPassword"
            type="button"
            variant="ghost"
            size="sm"
            @click="usePassword = true"
        >
            Use your password
        </Button>
    </EmailCodeForm>

    <template v-else>
        <PasskeyVerify
            v-if="hasPasskeys"
            :routes="{
                options: confirmOptions(),
                submit: confirmStore(),
            }"
            label="Confirm with passkey"
            loading-label="Confirming..."
            :separator="
                hasPassword ? 'Or with your password' : 'Or with a code'
            "
        />

        <Form
            v-if="hasPassword"
            v-bind="store.form()"
            reset-on-success
            v-slot="{ errors, processing }"
            class="mb-4 space-y-6"
        >
            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    class="mt-1 block w-full"
                    required
                    autocomplete="current-password"
                    autofocus
                />
                <InputError :message="errors.password" />
            </div>

            <Button
                class="w-full"
                :disabled="processing"
                data-test="confirm-password-button"
            >
                <Spinner v-if="processing" />
                Confirm
            </Button>
        </Form>

        <form class="grid gap-2" @submit.prevent="askForCode">
            <Button
                type="submit"
                :variant="hasPassword ? 'ghost' : 'default'"
                :disabled="form.processing"
            >
                <Spinner v-if="form.processing" />
                {{
                    hasPassword
                        ? 'Use a code instead'
                        : reachesInbox
                          ? 'Email me a code'
                          : 'Get a code'
                }}
            </Button>
            <InputError
                class="text-center"
                :message="$page.props.errors.email"
            />
        </form>
    </template>
</template>
