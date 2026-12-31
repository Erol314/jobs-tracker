<script setup lang="ts">
import type { UrlMethodPair } from '@inertiajs/core';
import { useForm } from '@inertiajs/vue3';
import { useIntervalFn } from '@vueuse/core';
import { onMounted, ref, useId, useTemplateRef, watch } from 'vue';
import CodeInTerminal from '@/components/CodeInTerminal.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

/** The second step of signing in or confirming by email: typing in the 6 digits, or asking for new ones. */
const props = defineProps<{
    code: { email: string; resendIn: number };
    check: UrlMethodPair;
    resend: UrlMethodPair;
    button: string;
    /** True when the app cannot send email: the code is then where the app runs. */
    inTerminal?: boolean;
}>();

const LENGTH = 6;
const id = useId();
const box = useTemplateRef<HTMLElement>('box');
const form = useForm({ code: '' });
const again = useForm({ email: props.code.email });
const said = ref('');

const focus = () => box.value?.querySelector('input')?.focus();
onMounted(focus);

const submit = () => {
    if (form.processing) return;
    said.value = '';
    form.submit(props.check, {
        onError: () => {
            form.reset();
            focus();
        },
    });
};

const wait = ref(props.code.resendIn);
useIntervalFn(() => {
    if (wait.value > 0) wait.value--;
}, 1000);
watch(
    () => props.code,
    (code) => (wait.value = code.resendIn),
);
const sendAgain = () => {
    form.clearErrors();
    again.submit(props.resend, {
        onSuccess: () => {
            said.value =
                'A new code is on its way. The one before no longer works.';
            focus();
        },
    });
};
const digits = (pasted?: string) => (pasted ?? '').replace(/\D/g, '');
</script>

<template>
    <form class="space-y-6" @submit.prevent="submit">
        <div ref="box" class="grid justify-items-center gap-3">
            <Label :for="id">6-digit code</Label>
            <InputOTP
                :id="id"
                v-model="form.code"
                name="code"
                :maxlength="LENGTH"
                pattern="^\d+$"
                inputmode="numeric"
                autocomplete="one-time-code"
                :paste-transformer="digits"
                @complete="submit"
            >
                <InputOTPGroup>
                    <InputOTPSlot
                        v-for="n in LENGTH"
                        :key="n"
                        :index="n - 1"
                        class="size-11 bg-card text-lg"
                    />
                </InputOTPGroup>
            </InputOTP>
            <InputError
                class="text-center"
                :message="form.errors.code ?? again.errors.email"
            />
        </div>

        <Button
            type="submit"
            class="w-full"
            :disabled="form.processing || form.code.length < LENGTH"
        >
            <Spinner v-if="form.processing" />
            {{ button }}
        </Button>

        <div
            class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-sm"
        >
            <Button
                type="button"
                variant="ghost"
                size="sm"
                :disabled="wait > 0 || again.processing"
                @click="sendAgain"
            >
                <Spinner v-if="again.processing" />
                {{
                    wait > 0 ? `Send a new code (${wait} s)` : 'Send a new code'
                }}
            </Button>
            <slot />
        </div>
        <p
            role="status"
            class="text-center text-sm text-muted-foreground empty:hidden"
        >
            {{ said }}
        </p>
        <CodeInTerminal v-if="inTerminal" />
    </form>
</template>
