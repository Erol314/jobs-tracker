<script setup lang="ts">
import { Form, Head, setLayoutProps, useForm } from '@inertiajs/vue3';
import { computed, ref, watch, watchEffect } from 'vue';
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
    hasPassword: boolean;
    hasPasskeys: boolean;
    canResetPassword: boolean;
}>();

// Without a mail server a code means a trip to the terminal: an owner with a password starts with that instead.
const firstStep = () =>
    !props.reachesInbox && props.hasPassword ? 'password' : 'email';
const step = ref<'email' | 'code' | 'password'>(
    props.code ? 'code' : firstStep(),
);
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
    if (step.value === 'code' && props.code)
        return {
            title: props.reachesInbox ? 'Check your email' : 'Find your code',
            description: codeSentTo(
                props.code.email,
                props.reachesInbox,
                false,
            ),
        };
    if (step.value === 'password')
        return {
            title: 'Sign in',
            description: 'Enter your email and password.',
        };

    return {
        title: 'Sign in',
        description: props.reachesInbox
            ? 'Enter your email and get a 6-digit code.'
            : 'Enter your email. This app cannot send email yet, ' +
              'so the 6-digit code shows in the terminal where it runs.',
    };
});
watchEffect(() => setLayoutProps(heading.value));
</script>

<template>
    <Head title="Sign in" />

    <div
        v-if="status"
        class="mb-4 text-center text-sm font-medium text-success"
    >
        {{ status }}
    </div>

    <EmailCodeForm
        v-if="step === 'code' && code"
        :code="code"
        :check="signIn()"
        :resend="send()"
        button="Sign in"
        :in-terminal="!reachesInbox"
    >
        <Button type="button" variant="ghost" size="sm" @click="step = 'email'">
            Use another email
        </Button>
        <Button
            v-if="hasPassword"
            type="button"
            variant="ghost"
            size="sm"
            @click="step = 'password'"
        >
            Use your password instead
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
            <!-- Without a password, the only other way in when codes are locked out for the day. -->
            <TextLink
                v-else-if="canResetPassword"
                :href="request()"
                class="text-center text-sm"
            >
                No luck with codes? Set a password by email
            </TextLink>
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
                    <!-- The reset link goes by email: without a mail server,
                         a code from the terminal is the way in instead. -->
                    <TextLink
                        v-if="canResetPassword && reachesInbox"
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
            <Button
                type="button"
                variant="ghost"
                class="h-auto min-h-9 whitespace-normal"
                @click="step = 'email'"
            >
                {{
                    reachesInbox
                        ? 'Use a code instead'
                        : 'Get a code in the terminal instead'
                }}
            </Button>
        </Form>
    </template>
</template>
