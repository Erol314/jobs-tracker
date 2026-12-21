<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { create, store } from '@/routes/jobs';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Add job', href: create() }] },
});

const form = useForm({ url: '', text: '' });
const submit = () => form.submit(store());
</script>

<template>
    <Head title="Add job" />

    <form
        class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4"
        @submit.prevent="submit"
    >
        <Heading
            title="Add a job"
            description="Paste the job link. If the page needs a login (LinkedIn) or doesn't load, paste the description too."
        />
        <div class="grid gap-2">
            <Label for="url">Job link</Label>
            <Input
                id="url"
                v-model="form.url"
                type="url"
                placeholder="Link to the job posting"
            />
            <InputError :message="form.errors.url" />
        </div>
        <div class="grid gap-2">
            <Label for="text"
                >Job description (optional when the link works)</Label
            >
            <textarea
                id="text"
                v-model="form.text"
                rows="12"
                class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            />
            <InputError :message="form.errors.text" />
        </div>
        <div>
            <Button :disabled="form.processing">Add job</Button>
        </div>
    </form>
</template>
