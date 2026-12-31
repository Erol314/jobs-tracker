<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import EmailCodeForm from '@/components/EmailCodeForm.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { codeSentTo } from '@/lib/codeSentTo';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Profile settings',
                href: edit(),
            },
        ],
    },
});

const props = defineProps<{
    hasPassword: boolean;
    /** A new address waiting for its code: it replaces the current one only once the code is typed in. */
    emailCode: { email: string; resendIn: number } | null;
    reachesInbox: boolean;
}>();

const page = usePage();
const user = computed(() => page.props.auth.user);
const codeHint = computed(() =>
    props.emailCode
        ? `${codeSentTo(props.emailCode.email, props.reachesInbox, true)} ` +
          `Until then you keep signing in with ${user.value.email}.`
        : '',
);
</script>

<template>
    <Head title="Profile settings" />

    <h1 class="sr-only">Profile settings</h1>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Profile"
            description="Update your name and email address"
        />

        <Form
            v-bind="ProfileController.update.form()"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="name">Name</Label>
                <Input
                    id="name"
                    class="mt-1 block w-full"
                    name="name"
                    :default-value="user.name"
                    required
                    autocomplete="name"
                    placeholder="Full name"
                />
                <InputError class="mt-2" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    class="mt-1 block w-full"
                    name="email"
                    :default-value="user.email"
                    required
                    autocomplete="username"
                    placeholder="Email address"
                />
                <InputError
                    class="mt-2"
                    :message="errors.email ?? page.props.errors.email"
                />
            </div>

            <div v-if="page.props.mustVerifyEmail && !user.email_verified_at">
                <p class="-mt-4 text-sm text-muted-foreground">
                    Your email address is unverified.
                    <Link
                        :href="send()"
                        as="button"
                        :class="[
                            'text-foreground underline decoration-muted-foreground/40 underline-offset-4',
                            'transition-colors duration-300 ease-out hover:decoration-current!',
                        ]"
                    >
                        Click here to re-send the verification email.
                    </Link>
                </p>

                <div
                    v-if="page.props.status === 'verification-link-sent'"
                    class="mt-2 text-sm font-medium text-success"
                >
                    A new verification link has been sent to your email address.
                </div>
            </div>

            <div class="flex items-center gap-4">
                <Button :disabled="processing" data-test="update-profile-button"
                    >Save</Button
                >
            </div>
        </Form>

        <section
            v-if="emailCode"
            class="space-y-4 rounded-lg border p-4"
            data-test="email-code"
        >
            <Heading
                variant="small"
                :title="`Confirm ${emailCode.email}`"
                :description="codeHint"
            />
            <EmailCodeForm
                :code="emailCode"
                :check="ProfileController.confirmEmail()"
                :resend="ProfileController.sendEmailCode()"
                button="Change my address"
                :in-terminal="!reachesInbox"
            />
        </section>
    </div>

    <DeleteUser :has-password="hasPassword" />
</template>
