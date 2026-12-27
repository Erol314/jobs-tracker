<script setup lang="ts">
import { Form, Head, setLayoutProps, useForm } from '@inertiajs/vue3';
import { computed, ref, watch, watchEffect } from 'vue';
import CopyValue from '@/components/CopyValue.vue';
import EmailCodeForm from '@/components/EmailCodeForm.vue';
import InputError from '@/components/InputError.vue';
import PasskeyVerify from '@/components/PasskeyVerify.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { codeSentTo } from '@/lib/codeSentTo';
import { send, signIn } from '@/routes/email-code';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

const props = defineProps<{
    status?: string;
    code: { email: string; resendIn: number } | null;
    /** False without a mail server: the code is then found where the app runs. */
    reachesInbox: boolean;
    /** Set while the app has no account: made "here" with a code, or only in the "terminal". */
    newOwner: 'here' | 'terminal' | null;
    hasPassword: boolean;
    hasPasskeys: boolean;
    canResetPassword: boolean;
}>();

const step = ref<'email' | 'code' | 'password'>(props.code ? 'code' : 'email');
const form = useForm({ email: props.code?.email ?? '' });
// A code that ran out or was tried too often is gone: back to the first step, where the reason is shown.
watch(
    () => props.code,
    (code) => {
        if (step.value !== 'password') step.value = code ? 'code' : 'email';
    },
);
const askForCode = () =>
    form.submit(send(), { onSuccess: () => (step.value = 'code') });

const heading = computed(() => {
    if (props.newOwner === 'terminal')
        return {
            title: 'This app has no account',
            description:
                'It still holds the data of the one that was deleted. To make a new one, run this in the app’s folder:',
        };
    if (step.value === 'code' && props.code)
        return {
            title: props.reachesInbox
                ? 'Check your email'
                : 'Look where the app runs',
            description: codeSentTo(
                props.code.email,
                props.reachesInbox,
                props.newOwner === 'here',
            ),
        };
    if (step.value === 'password')
        return {
            title: 'Sign in',
            description: 'Enter your email and password.',
        };

    return props.newOwner === 'here'
        ? {
              title: 'Welcome',
              description:
                  'Enter your email to make your account. A 6-digit code proves that it is yours, so no password.',
          }
        : {
              title: 'Sign in',
              description: 'Enter your email and get a 6-digit code.',
          };
});
watchEffect(() => setLayoutProps(heading.value));
</script>

<template>
    <Head :title="newOwner ? 'Welcome' : 'Sign in'" />

    <div
        v-if="status"
        class="text-success mb-4 text-center text-sm font-medium"
    >
        {{ status }}
    </div>

    <p v-if="newOwner === 'terminal'" class="text-center">
        <CopyValue value="php artisan app:create-owner you@example.com" />
    </p>

    <EmailCodeForm
        v-else-if="step === 'code' && code"
        :code="code"
        :check="signIn()"
        :resend="send()"
        :button="newOwner ? 'Make my account' : 'Sign in'"
    >
        <Button type="button" variant="ghost" size="sm" @click="step = 'email'">
            Use another email
        </Button>
    </EmailCodeForm>

    <template v-else>
        <PasskeyVerify
            v-if="hasPasskeys"
            :separator="
                step === 'email' ? 'Or with a code' : 'Or with a password'
            "
        />

        <form
            v-if="step !== 'password'"
            class="grid gap-6"
            @submit.prevent="askForCode"
        >
            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    v-model="form.email"
                    v-focus
                    type="email"
                    name="email"
                    required
                    autocomplete="email"
                    placeholder="email@example.com"
                />
                <InputError
                    :message="form.errors.email ?? $page.props.errors.email"
                />
            </div>
            <Button type="submit" class="w-full" :disabled="form.processing">
                <Spinner v-if="form.processing" />
                {{ reachesInbox ? 'Email me a code' : 'Get a code' }}
            </Button>
            <Button
                v-if="hasPassword"
                type="button"
                variant="ghost"
                @click="step = 'password'"
            >
                Use your password instead
            </Button>
        </form>

        <Form
            v-else
            v-bind="store.form()"
            :reset-on-success="['password']"
            v-slot="{ errors, processing }"
            class="grid gap-6"
        >
            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    v-model="form.email"
                    type="email"
                    name="email"
                    required
                    v-focus="!form.email"
                    autocomplete="username"
                    placeholder="email@example.com"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <div class="flex items-center justify-between">
                    <Label for="password">Password</Label>
                    <TextLink
                        v-if="canResetPassword"
                        :href="request()"
                        class="text-sm"
                    >
                        Forgot your password?
                    </TextLink>
                </div>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    :autofocus="form.email !== ''"
                    autocomplete="current-password"
                    placeholder="Password"
                />
                <InputError :message="errors.password" />
            </div>

            <Label for="remember" class="flex items-center space-x-3">
                <Checkbox id="remember" name="remember" />
                <span>Remember me</span>
            </Label>

            <Button
                type="submit"
                class="w-full"
                :disabled="processing"
                data-test="login-button"
            >
                <Spinner v-if="processing" />
                Sign in
            </Button>
            <Button type="button" variant="ghost" @click="step = 'email'">
                Use a code instead
            </Button>
        </Form>
    </template>
</template>
