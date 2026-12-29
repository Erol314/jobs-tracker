<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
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
        <div class="grid content-start gap-2">
            <Label for="url">Job link</Label>
            <Input
                id="url"
                v-model="form.url"
                type="url"
                placeholder="Link to the job posting"
            />
            <InputError :message="form.errors.url" />
        </div>
        <div class="grid content-start gap-2">
            <Label for="text"
                >Job description (optional when the link works)</Label
            >
            <Textarea id="text" v-model="form.text" rows="12" />
            <InputError :message="form.errors.text" />
        </div>
        <div>
            <Button :disabled="form.processing">Add job</Button>
        </div>
    </form>
</template>
